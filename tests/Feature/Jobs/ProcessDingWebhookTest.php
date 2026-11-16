<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProcessDingWebhook;
use App\Models\Country;
use App\Models\Operator;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\DingConnectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProcessDingWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_ding_callback_is_logged_with_reason_and_transaction_details(): void
    {
        $logPath = storage_path('logs/recharge-failures-webhook-test-'.uniqid().'.log');
        config(['logging.channels.recharge_failures.path' => $logPath]);
        Log::forgetChannel('recharge_failures');

        try {
            $user = User::factory()->create(['role' => 'retailer']);
            Wallet::query()->create(['user_id' => $user->id, 'balance' => 0]);

            $country = Country::query()->create([
                'name' => 'United Kingdom',
                'iso_code' => 'GB',
                'iso_code_3' => 'GBR',
                'currency' => 'GBP',
                'is_active' => true,
            ]);
            $operator = Operator::query()->create([
                'name' => 'Vodafone',
                'slug' => 'vodafone',
                'provider_code' => 'VF',
                'country_id' => $country->id,
                'is_active' => true,
            ]);
            $transaction = Transaction::query()->create([
                'user_id' => $user->id,
                'mobile_number' => '447700900123',
                'operator_id' => $operator->id,
                'country_id' => $country->id,
                'amount' => 5,
                'send_value' => 5,
                'send_currency' => 'GBP',
                'sku_code' => 'VF-5',
                'provider_code' => 'VF',
                'gateway' => 'ding',
                'ding_transaction_id' => 'DING-123',
                'status' => 'processing',
            ]);

            (new ProcessDingWebhook([
                'TransactionId' => 'DING-123',
                'Status' => 'FAILED',
                'FailureReason' => 'Subscriber unavailable',
            ]))->handle($this->mock(DingConnectService::class));

            $this->assertDatabaseHas('transactions', [
                'id' => $transaction->id,
                'status' => 'failed',
                'failure_reason' => 'Subscriber unavailable',
            ]);
            $this->assertFileExists($logPath);
            $logContents = file_get_contents($logPath);
            $this->assertIsString($logContents);
            $this->assertStringContainsString('Subscriber unavailable', $logContents);
            $this->assertStringContainsString((string) $transaction->id, $logContents);
        } finally {
            Log::forgetChannel('recharge_failures');

            if (is_file($logPath)) {
                unlink($logPath);
            }
        }
    }

    public function test_failed_ding_callback_without_a_reason_logs_a_fallback(): void
    {
        $logPath = storage_path('logs/recharge-failures-webhook-test-'.uniqid().'.log');
        config(['logging.channels.recharge_failures.path' => $logPath]);
        Log::forgetChannel('recharge_failures');

        try {
            $user = User::factory()->create(['role' => 'retailer']);
            Wallet::query()->create(['user_id' => $user->id, 'balance' => 0]);

            $country = Country::query()->create([
                'name' => 'United Kingdom',
                'iso_code' => 'GB',
                'iso_code_3' => 'GBR',
                'currency' => 'GBP',
                'is_active' => true,
            ]);
            $operator = Operator::query()->create([
                'name' => 'Vodafone',
                'slug' => 'vodafone',
                'provider_code' => 'VF',
                'country_id' => $country->id,
                'is_active' => true,
            ]);
            $transaction = Transaction::query()->create([
                'user_id' => $user->id,
                'mobile_number' => '447700900123',
                'operator_id' => $operator->id,
                'country_id' => $country->id,
                'amount' => 5,
                'send_value' => 5,
                'send_currency' => 'GBP',
                'sku_code' => 'VF-5',
                'provider_code' => 'VF',
                'gateway' => 'ding',
                'ding_transaction_id' => 'DING-456',
                'status' => 'processing',
            ]);

            (new ProcessDingWebhook([
                'TransactionId' => 'DING-456',
                'Status' => 'FAILED',
            ]))->handle($this->mock(DingConnectService::class));

            $this->assertDatabaseHas('transactions', [
                'id' => $transaction->id,
                'status' => 'failed',
                'failure_reason' => 'DingConnect reported a failed recharge.',
            ]);
            $this->assertFileExists($logPath);
            $logContents = file_get_contents($logPath);
            $this->assertIsString($logContents);
            $this->assertStringContainsString('DingConnect reported a failed recharge.', $logContents);
        } finally {
            Log::forgetChannel('recharge_failures');

            if (is_file($logPath)) {
                unlink($logPath);
            }
        }
    }
}
