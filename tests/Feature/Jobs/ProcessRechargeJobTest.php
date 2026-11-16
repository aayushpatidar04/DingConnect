<?php

namespace Tests\Feature\Jobs;

use App\Events\RechargeFailed;
use App\Events\RechargeProcessing;
use App\Jobs\ProcessRechargeJob;
use App\Models\Country;
use App\Models\Operator;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\DingConnectService;
use App\Services\ValuetopupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ProcessRechargeJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_gateway_response_is_logged_with_reason_and_transaction_details(): void
    {
        Event::fake([RechargeProcessing::class, RechargeFailed::class]);
        $logPath = $this->useTemporaryRechargeLog();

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
                'status' => 'pending',
            ]);

            $dingService = $this->mock(DingConnectService::class);
            $dingService->shouldReceive('sendTransfer')
                ->once()
                ->andReturn(['success' => false, 'error' => 'Provider rejected the transfer']);

            (new ProcessRechargeJob($transaction))->handle(
                $dingService,
                $this->mock(ValuetopupService::class),
            );

            $this->assertDatabaseHas('transactions', [
                'id' => $transaction->id,
                'status' => 'failed',
                'failure_reason' => 'Provider rejected the transfer',
            ]);
            $this->assertFileExists($logPath);
            $logContents = file_get_contents($logPath);
            $this->assertIsString($logContents);
            $this->assertStringContainsString('Provider rejected the transfer', $logContents);
            $this->assertStringContainsString((string) $transaction->id, $logContents);
        } finally {
            $this->removeTemporaryRechargeLog($logPath);
        }
    }

    public function test_terminal_job_exception_is_logged_with_exception_reason(): void
    {
        $logPath = $this->useTemporaryRechargeLog();

        try {
            $transaction = new Transaction([
                'gateway' => 'valuetopup',
                'provider_code' => 'VT-123',
                'sku_code' => 'SKU-123',
            ]);
            $transaction->setAttribute('id', 12345);

            (new ProcessRechargeJob($transaction))->failed(new RuntimeException('Provider connection timed out'));

            $this->assertFileExists($logPath);
            $logContents = file_get_contents($logPath);
            $this->assertIsString($logContents);
            $this->assertStringContainsString('Provider connection timed out', $logContents);
            $this->assertStringContainsString('RuntimeException', $logContents);
            $this->assertStringContainsString('12345', $logContents);
        } finally {
            $this->removeTemporaryRechargeLog($logPath);
        }
    }

    private function useTemporaryRechargeLog(): string
    {
        $path = storage_path('logs/recharge-failures-test-'.uniqid().'.log');

        config(['logging.channels.recharge_failures.path' => $path]);
        Log::forgetChannel('recharge_failures');

        return $path;
    }

    private function removeTemporaryRechargeLog(string $path): void
    {
        Log::forgetChannel('recharge_failures');

        if (is_file($path)) {
            unlink($path);
        }
    }
}
