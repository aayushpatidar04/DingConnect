<?php

namespace Tests\Feature\Admin;

use App\Models\Country;
use App\Models\Operator;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TransactionIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_filters_transactions_by_retailer_postcode_and_city(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $retailerWithMatchingPostcode = User::factory()->create([
            'role' => 'retailer',
            'postcode' => 'SW1A 1AA',
            'city' => 'London',
        ]);
        $retailerWithNonMatchingPostcode = User::factory()->create([
            'role' => 'retailer',
            'postcode' => 'AB1 2CD',
            'city' => 'Manchester',
        ]);
        $country = Country::create([
            'name' => 'United Kingdom',
            'iso_code' => 'GB',
        ]);
        $operator = Operator::create([
            'name' => 'Test Operator',
            'slug' => 'test-operator',
            'provider_code' => 'TEST',
            'country_id' => $country->id,
        ]);
        $matchingTransaction = Transaction::create([
            'user_id' => $retailerWithMatchingPostcode->id,
            'mobile_number' => '447700900123',
            'operator_id' => $operator->id,
            'country_id' => $country->id,
            'amount' => 10,
            'status' => 'failed',
            'receipt_number' => 'MATCHING-RECEIPT',
        ]);
        Transaction::create([
            'user_id' => $retailerWithNonMatchingPostcode->id,
            'mobile_number' => 'SW1A-7700900123',
            'operator_id' => $operator->id,
            'country_id' => $country->id,
            'amount' => 10,
            'status' => 'success',
            'receipt_number' => 'OTHER-RECEIPT',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'search' => 'SW1A',
                'status' => 'failed',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.search', 'SW1A')
                ->where('filters.status', 'failed')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.id', $matchingTransaction->id)
            );

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'search' => 'Lond',
                'status' => 'failed',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'Lond')
                ->where('filters.status', 'failed')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.id', $matchingTransaction->id)
            );
    }
}
