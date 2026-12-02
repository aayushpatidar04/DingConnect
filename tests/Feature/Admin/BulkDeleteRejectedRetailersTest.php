<?php

namespace Tests\Feature\Admin;

use App\Models\Country;
use App\Models\Operator;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletLedger;
use App\Models\WalletTopup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkDeleteRejectedRetailersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_permanently_delete_multiple_rejected_retailers_without_financial_history(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $retailers = collect([
            User::factory()->create(['role' => 'retailer', 'kyc_status' => 'rejected', 'is_active' => false]),
            User::factory()->create(['role' => 'retailer', 'kyc_status' => 'rejected', 'is_active' => false]),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.retailers.index'))
            ->delete(route('admin.retailers.bulk-delete-rejected'), [
                'retailer_ids' => $retailers->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.retailers.index'))
            ->assertSessionHas('success', '2 rejected retailer(s) permanently deleted.');

        foreach ($retailers as $retailer) {
            $this->assertDatabaseMissing('users', ['id' => $retailer->id]);
        }
    }

    public function test_admin_cannot_delete_a_mixed_selection_with_non_rejected_retailers(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $rejectedRetailer = User::factory()->create([
            'role' => 'retailer',
            'kyc_status' => 'rejected',
            'is_active' => false,
        ]);
        $approvedRetailer = User::factory()->create([
            'role' => 'retailer',
            'kyc_status' => 'approved',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.retailers.index'))
            ->delete(route('admin.retailers.bulk-delete-rejected'), [
                'retailer_ids' => [$rejectedRetailer->id, $approvedRetailer->id],
            ])
            ->assertRedirect(route('admin.retailers.index'))
            ->assertSessionHasErrors('retailer_ids');

        $this->assertModelExists($rejectedRetailer);
        $this->assertModelExists($approvedRetailer);
    }

    #[DataProvider('financialHistoryTypes')]
    public function test_financial_history_prevents_permanent_deletion(string $historyType): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $retailer = User::factory()->create([
            'role' => 'retailer',
            'kyc_status' => 'rejected',
            'is_active' => false,
        ]);
        $retailerWithoutHistory = User::factory()->create([
            'role' => 'retailer',
            'kyc_status' => 'rejected',
            'is_active' => false,
        ]);
        $this->createFinancialHistory($retailer, $historyType);

        $this->actingAs($admin)
            ->from(route('admin.retailers.index'))
            ->delete(route('admin.retailers.bulk-delete-rejected'), [
                'retailer_ids' => [$retailer->id, $retailerWithoutHistory->id],
            ])
            ->assertRedirect(route('admin.retailers.index'))
            ->assertSessionHasErrors('retailer_ids');

        $this->assertModelExists($retailer);
        $this->assertModelExists($retailerWithoutHistory);
    }

    public static function financialHistoryTypes(): array
    {
        return [
            'transactions' => ['transaction'],
            'transaction admin references' => ['transaction_admin_reference'],
            'wallet top-ups' => ['wallet_topup'],
            'wallet ledger entries' => ['wallet_ledger'],
        ];
    }

    private function createFinancialHistory(User $retailer, string $historyType): void
    {
        if (in_array($historyType, ['transaction', 'transaction_admin_reference'], true)) {
            $country = Country::query()->create([
                'name' => 'United Kingdom',
                'iso_code' => 'GB',
            ]);
            $operator = Operator::query()->create([
                'name' => 'Test Operator',
                'slug' => 'test-operator',
                'provider_code' => 'TEST',
                'country_id' => $country->id,
            ]);
            $transactionOwner = $historyType === 'transaction'
                ? $retailer
                : User::factory()->create(['role' => 'retailer']);

            $transaction = Transaction::query()->create([
                'user_id' => $transactionOwner->id,
                'mobile_number' => '447700900123',
                'operator_id' => $operator->id,
                'country_id' => $country->id,
                'amount' => 10,
                'status' => 'success',
            ]);

            if ($historyType === 'transaction_admin_reference') {
                $transaction->forceFill(['admin_id' => $retailer->id])->save();
            }

            return;
        }

        if ($historyType === 'wallet_topup') {
            WalletTopup::query()->create([
                'user_id' => $retailer->id,
                'amount' => 10,
                'total_charged' => 10,
                'payment_method' => 'wallet',
                'payment_gateway' => 'admin',
                'status' => 'completed',
            ]);

            return;
        }

        if ($historyType === 'wallet_ledger') {
            $wallet = Wallet::query()->create([
                'user_id' => $retailer->id,
                'balance' => 0,
            ]);
            WalletLedger::query()->create([
                'wallet_id' => $wallet->id,
                'type' => 'refund',
                'amount' => 1,
                'balance_before' => 1,
                'balance_after' => 0,
                'created_at' => now(),
            ]);

            return;
        }

        throw new \LogicException("Unknown financial history type: {$historyType}");
    }
}
