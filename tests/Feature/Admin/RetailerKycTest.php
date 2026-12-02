<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetailerKycTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejecting_a_retailer_marks_them_inactive(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $retailer = User::factory()->create([
            'role' => 'retailer',
            'is_active' => true,
            'kyc_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.retailers.index'))
            ->post(route('admin.retailers.kyc', $retailer), [
                'action' => 'reject',
                'rejection_reason' => 'Verification documents were insufficient.',
            ])
            ->assertRedirect(route('admin.retailers.index'))
            ->assertSessionHas('success', 'Verification rejected successfully!');

        $retailer->refresh();

        $this->assertSame('rejected', $retailer->kyc_status);
        $this->assertFalse($retailer->is_active);
    }
}
