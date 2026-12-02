<?php

namespace Tests\Feature\Admin;

use App\Models\Country;
use App\Models\Operator;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DingConnectService;
use App\Services\ValuetopupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_shows_monthly_retailer_transaction_breakdown(): void
    {
        $this->mock(DingConnectService::class)
            ->shouldReceive('getBalance')
            ->once()
            ->andReturn(['data' => ['ResultCode' => 1, 'Balance' => 12.5, 'CurrencyIso' => 'GBP']]);
        $this->mock(ValuetopupService::class)
            ->shouldReceive('balance')
            ->once()
            ->andReturn(['responseCode' => '000', 'payLoad' => ['balance' => 23.5]]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $retailer = User::factory()->create(['role' => 'retailer']);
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

        $this->createTransaction($retailer, $operator, 'success', 'mobile_topup', 'Immediate');
        $this->createTransaction($retailer, $operator, 'failed', 'data', 'Immediate');
        $this->createTransaction($retailer, $operator, 'processing', 'pin', 'ReadReceipt');
        $this->createTransaction($retailer, $operator, 'success', 'mobile_topup', 'ReadReceipt');
        $this->createTransaction($retailer, $operator, 'failed', 'pin', 'Immediate');
        $this->createTransaction($retailer, $operator, 'pending', 'pin', 'Manual');
        $previousYearTransaction = $this->createTransaction($retailer, $operator, 'success', 'mobile_topup', 'Immediate');
        $previousYearTransaction->forceFill(['created_at' => now()->subYear()])->save();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->has('topRetailers', 1)
                ->where('topRetailers.0.month_sim_topups', 3)
                ->where('topRetailers.0.month_pin_used', 2)
                ->where('topRetailers.0.month_success', 2)
                ->where('topRetailers.0.month_transactions', 6)
            );
    }

    private function createTransaction(
        User $retailer,
        Operator $operator,
        string $status,
        string $productType,
        string $redemptionType,
    ): Transaction {
        return Transaction::query()->create([
            'user_id' => $retailer->id,
            'mobile_number' => '447700900123',
            'operator_id' => $operator->id,
            'country_id' => $operator->country_id,
            'amount' => 10,
            'status' => $status,
            'product_type' => $productType,
            'redemption_type' => $redemptionType,
        ]);
    }
}
