<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAddressAndLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_complete_onboarding_and_manage_addresses(): void
    {
        $customer = User::create([
            'name' => 'New User',
            'email' => 'newcust@example.com',
            'phone' => '+919876543210',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);

        // Onboarding
        $this->actingAs($customer, 'web')
            ->post(route('onboarding.store'), [
                'name' => 'Aarav Sharma',
                'default_city' => 'Bengaluru',
            ])
            ->assertRedirect(route('dashboard'));

        $customer->refresh();
        $this->assertSame('Bengaluru', $customer->default_city);
        $this->assertNotNull($customer->onboarding_completed_at);

        // Create first address (auto-default)
        $this->actingAs($customer, 'web')
            ->post(route('addresses.store'), [
                'label' => 'Home',
                'recipient_name' => 'Aarav Sharma',
                'phone' => '+919876543210',
                'address_line_1' => '12 MG Road',
                'city' => 'Bengaluru',
                'postal_code' => '560001',
                'latitude' => 12.9715987,
                'longitude' => 77.5945627,
            ])
            ->assertRedirect();

        $first = CustomerAddress::where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($first->is_default);

        // Create second address and set default
        $this->actingAs($customer, 'web')
            ->post(route('addresses.store'), [
                'label' => 'Office',
                'recipient_name' => 'Aarav Sharma',
                'phone' => '+919876543210',
                'address_line_1' => '45 Outer Ring Road',
                'city' => 'Bengaluru',
                'is_default' => '1',
            ])
            ->assertRedirect();

        $second = CustomerAddress::where('user_id', $customer->id)->where('label', 'Office')->firstOrFail();
        $this->assertTrue($second->is_default);
        $this->assertFalse($first->fresh()->is_default);

        // Delete address
        $this->actingAs($customer, 'web')
            ->delete(route('addresses.destroy', $first))
            ->assertRedirect();
        $this->assertDatabaseMissing('customer_addresses', ['id' => $first->id]);
    }

    public function test_customer_cannot_modify_another_customers_address(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-addr@example.com',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        $attacker = User::create([
            'name' => 'Attacker',
            'email' => 'attacker-addr@example.com',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        $address = $owner->addresses()->create([
            'label' => 'Home',
            'recipient_name' => 'Owner',
            'phone' => '+919000000001',
            'address_line_1' => 'Secret Street',
            'city' => 'Pune',
            'is_default' => true,
        ]);

        $this->actingAs($attacker, 'web')
            ->delete(route('addresses.destroy', $address))
            ->assertForbidden();

        $this->actingAs($attacker, 'web')
            ->patch(route('addresses.default', $address))
            ->assertForbidden();
    }
}
