<?php

namespace App\Jobs;

use App\Events\RechargeSuccess;
use App\Models\Transaction;
use App\Services\DingConnectService;
use App\Services\WalletService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessDingWebhook implements ShouldQueue
{
    use Dispatchable, Queueable;

    public array $payload;

    public int $timeout = 30;

    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    public function handle(DingConnectService $ding): void
    {
        \Log::info(json_encode($this->payload));
        try {
            $transactionId = $this->payload['TransactionId'] ?? null;
            if (! $transactionId) {
                Log::warning('Ding webhook missing TransactionId');

                return;
            }

            $transaction = DB::table('transactions')
                ->where('ding_transaction_id', $transactionId)
                ->first();

            if (! $transaction) {
                Log::warning('Ding webhook for unknown transaction', ['ding_transaction_id' => $transactionId]);

                return;
            }

            $statusMap = [
                'SUCCESSFUL' => 'success',
                'Success' => 'success',
                'FAILED' => 'failed',
                'Failure' => 'failed',
                'PENDING' => 'processing',
                'CANCELLED' => 'cancelled',
            ];

            $newStatus = $statusMap[strtoupper($this->payload['Status'] ?? '')] ?? 'processing';
            $failureReason = $this->payload['FailureReason']
                ?? $this->payload['Message']
                ?? (is_array($this->payload['ErrorCodes'] ?? null) ? ($this->payload['ErrorCodes'][0] ?? null) : null);
            $failureReason = is_scalar($failureReason) && trim((string) $failureReason) !== ''
                ? (string) $failureReason
                : null;

            if ($newStatus === 'failed' && $failureReason === null) {
                $failureReason = 'DingConnect reported a failed recharge.';
            }

            DB::table('transactions')->where('id', $transaction->id)->update([
                'status' => $newStatus,
                'failure_reason' => $failureReason,
                'callback_received' => true,
                'callback_received_at' => now(),
                'ding_response' => json_encode($this->payload),
                'updated_at' => now(),
            ]);

            $walletService = app(WalletService::class);

            // Success — convert hold into permanent debit
            if ($newStatus === 'success' && $transaction->status !== 'success') {
                $walletService->releaseHold(
                    $transaction->user_id,
                    (float) $transaction->send_value,
                    $transaction->id,
                    'Recharge confirmed by DingConnect — hold released'
                );
                $walletService->debit(
                    $transaction->user_id,
                    (float) $transaction->send_value,
                    $transaction->id,
                    "Mobile recharge to {$transaction->mobile_number}"
                );

                DB::table('transaction_commissions')->insert([
                    'transaction_id' => $transaction->id,
                    'user_id' => $transaction->user_id,
                    'operator_id' => $transaction->operator_id,
                    'amount' => $transaction->amount,
                    'commission_rate' => (float) config('platform.commission_default', 2.5),
                    'commission_amount' => ($transaction->amount * (float) config('platform.commission_default', 2.5)) / 100,
                    'created_at' => now(),
                ]);

                broadcast(new RechargeSuccess(Transaction::find($transaction->id)));
            }

            // Failure — refund the hold back to balance
            if ($newStatus === 'failed') {
                $walletService->releaseHold(
                    $transaction->user_id,
                    (float) $transaction->send_value,
                    $transaction->id,
                    "Recharge failed: {$failureReason}"
                );

                Log::channel('recharge_failures')->error('Recharge failed', [
                    'transaction_id' => $transaction->id,
                    'gateway' => 'ding',
                    'provider_code' => $transaction->provider_code,
                    'sku_code' => $transaction->sku_code,
                    'reason' => $failureReason,
                ]);
            }

        } catch (\Throwable $e) {
            Log::channel('recharge_failures')->error('DingConnect recharge webhook processing failed', [
                'ding_transaction_id' => $this->payload['TransactionId'] ?? null,
                'reason' => $e->getMessage(),
                'exception_class' => $e::class,
            ]);
        }
    }
}
