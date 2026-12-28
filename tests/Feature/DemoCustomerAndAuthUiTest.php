<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\ServiceBooking;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoCustomerAndAuthUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_auth_pages_render_inside_maarto_site_layout(): void
    {
        foreach (['/login', '/login/otp'] as $uri) {
            $response = $this->get($uri);

            $response->assertStatus(200)
                ->assertSee('Services')
                ->assertSee('Products')
                ->assertSee('How It Works')
                ->assertSee('mh-navbar')
                ->assertSee('maarto-footer')
                ->assertDontSee('Sign in with Email')
                ->assertDontSee('Forgot password')
                ->assertDontSee('Create Account')
                ->assertDontSee('Continue with Google');
        }

        // Unified Mobile+OTP auth: /register redirects to /login (no separate signup page)
        $this->get('/register')->assertRedirect(route('login'));
        $this->get('/forgot-password')->assertNotFound();
    }

    public function test_demo_credentials_card_respects_demo_mode_configuration(): void
    {
        config()->set('app.demo_mode', false);
        config()->set('app.demo_customer_email', 'demo.customer@maarto.in');
        config()->set('app.demo_customer_password', 'Demo@12345');

        // Primary mobile-OTP login screen never exposes email demo credentials card
        $this->get('/login')
            ->assertStatus(200)
            ->assertDontSee('Demo Customer Account')
            ->assertDontSee('Copy All Credentials');

        config()->set('app.demo_mode', true);

        $this->get('/login')
            ->assertStatus(200)
            ->assertDontSee('Demo Customer Account');

        // ?mode=email no longer offers an alternative email/password login form
        $this->get('/login?mode=email')
            ->assertStatus(200)
            ->assertSee('Sign In to Maarto')
            ->assertDontSee('Sign In with Email')
            ->assertDontSee('type="password"', false);
    }

    public function test_demo_customer_seeder_is_idempotent_and_allows_customer_dashboard_flow(): void
    {
        config()->set('app.demo_customer_email', 'demo.customer@maarto.in');
        config()->set('app.demo_customer_password', 'Demo@12345');

        $this->seed(CatalogSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertEquals(1, User::where('email', 'demo.customer@maarto.in')->count());

        $customer = User::where('email', 'demo.customer@maarto.in')->firstOrFail();
        $this->assertSame('Maarto Demo Customer', $customer->name);
        $this->assertSame('active', $customer->status);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertEquals(2, CustomerAddress::where('user_id', $customer->id)->count());
        $this->assertGreaterThanOrEqual(2, ServiceBooking::where('user_id', $customer->id)->count());

        $order = Order::where('user_id', $customer->id)->where('order_number', 'MRT-ORD-DEMO-2001')->firstOrFail();
        $this->assertSame('pending', $order->payment_status);

        $this->assertEquals(2, DB::table('wallet_transactions')->where('user_id', $customer->id)->count());

        // Customer signs in via mobile OTP (legacy email/password POST /login is unavailable)
        $this->post('/login', [
            'email' => 'demo.customer@maarto.in',
            'password' => 'Demo@12345',
        ])->assertStatus(405);

        $this->actingAs($customer, 'web');

        // Dashboard renders populated demo items
        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Maarto Demo Customer')
            ->assertSee('MRT-BK-DEMO-1001')
            ->assertSee('MRT-ORD-DEMO-2001')
            ->assertSee('400.00');

        // Demo customer has zero admin privileges
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));

        // Logout works cleanly
        $this->post('/logout')->assertRedirect();
        $this->assertGuest('web');
    }
}
