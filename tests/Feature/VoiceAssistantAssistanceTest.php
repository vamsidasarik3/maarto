<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AiKnowledgeEntry;
use App\Models\AiPendingAction;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Admin\SettingsService;
use App\Services\VoiceAssistant\Tools\SearchKnowledgeBaseTool;
use Database\Seeders\KnowledgeBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class VoiceAssistantAssistanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'test-key-assist',
            'voice_assistant.gemini.text_model' => 'gemini-3.8-flash',
        ]);

        $this->seed(KnowledgeBaseSeeder::class);

        Setting::firstOrCreate(['key' => 'support_email'], ['value' => 'help@maarto.test', 'type' => 'string', 'group' => 'general']);
        Setting::firstOrCreate(['key' => 'support_phone'], ['value' => '+91 98000 00000', 'type' => 'string', 'group' => 'general']);
        Setting::firstOrCreate(['key' => 'default_delivery_charge'], ['value' => '49.00', 'type' => 'string', 'group' => 'commerce']);
        Setting::firstOrCreate(['key' => 'free_delivery_threshold'], ['value' => '999.00', 'type' => 'string', 'group' => 'commerce']);
        Setting::firstOrCreate(['key' => 'payment_cod_enabled'], ['value' => '1', 'type' => 'boolean', 'group' => 'commerce']);
        Setting::firstOrCreate(['key' => 'payment_wallet_enabled'], ['value' => '1', 'type' => 'boolean', 'group' => 'commerce']);
        Setting::firstOrCreate(['key' => 'payment_razorpay_enabled'], ['value' => '1', 'type' => 'boolean', 'group' => 'commerce']);
        app(SettingsService::class)->clearCache();
    }

    public function test_knowledge_base_returns_admin_entries_and_live_store_settings(): void
    {
        $tool = app(SearchKnowledgeBaseTool::class);
        $res = $tool->execute(['query' => 'payment methods delivery fee'], null);

        $this->assertTrue($res['data']['found']);
        $this->assertSame('help@maarto.test', $res['data']['live_store_settings']['support_email']);
        $this->assertSame(49.0, $res['data']['live_store_settings']['default_delivery_charge_inr']);
        $this->assertSame(999.0, $res['data']['live_store_settings']['free_delivery_threshold_inr']);
        $this->assertContains('Online Payment (Razorpay)', $res['data']['live_store_settings']['payment_methods_enabled']);
        $this->assertContains('Cash on Delivery (COD)', $res['data']['live_store_settings']['payment_methods_enabled']);
    }

    public function test_admin_can_crud_knowledge_base_entry(): void
    {
        $admin = AdminUser::create([
            'name' => 'KB Admin',
            'email' => 'kbadmin@maarto.test',
            'password' => bcrypt('password123'),
            'status' => 'active',
        ]);
        $viewPerm = Permission::firstOrCreate(['name' => 'voice_assistant.view', 'guard_name' => 'admin']);
        $managePerm = Permission::firstOrCreate(['name' => 'voice_assistant.manage', 'guard_name' => 'admin']);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/knowledge-base')
            ->assertOk()
            ->assertSee('How to Place a Product Order');

        $this->actingAs($admin, 'admin')
            ->post('/admin/knowledge-base', [
                'category' => 'faq',
                'title' => 'Do you offer weekend service?',
                'language' => 'en-IN',
                'content' => 'Yes, services run across all 4 standard slots seven days a week.',
                'keywords_text' => 'weekend, sunday, hours',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/knowledge-base');

        $this->assertDatabaseHas('ai_knowledge_entries', ['title' => 'Do you offer weekend service?']);

        $entry = AiKnowledgeEntry::where('title', 'Do you offer weekend service?')->firstOrFail();
        $this->actingAs($admin, 'admin')
            ->put("/admin/knowledge-base/{$entry->id}", [
                'category' => 'faq',
                'title' => 'Do you offer weekend service? (Updated)',
                'language' => 'en-IN',
                'content' => 'Updated weekend schedule details.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/knowledge-base');

        $this->assertDatabaseHas('ai_knowledge_entries', ['id' => $entry->id, 'title' => 'Do you offer weekend service? (Updated)']);
    }

    public function test_add_to_cart_requires_explicit_confirmation_before_mutating_cart(): void
    {
        $cat = Category::create(['name' => 'Home Care', 'slug' => 'home-care', 'is_active' => true]);
        $prod = Product::create([
            'category_id' => $cat->id,
            'title' => 'Eco Floor Cleaner',
            'slug' => 'eco-floor-cleaner',
            'price' => 299,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'add_to_cart', 'args' => ['product_slug' => 'eco-floor-cleaner', 'quantity' => 2]]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Please tap Add to Cart below to confirm adding 2 Eco Floor Cleaners.']]],
                ]],
            ]);

        $guest = ['maarto_va_guest_key' => 'guest-cart-confirm'];
        $res = $this->withSession($guest)->postJson('/voice-assistant/message', [
            'message' => 'Add 2 eco floor cleaners to my cart',
            'language' => 'en-IN',
        ]);

        $res->assertOk()
            ->assertJsonPath('pending_confirmation.tool_name', 'add_to_cart');

        // Cart MUST still be empty before explicit confirmation!
        $this->assertSame(0, Cart::count());

        $token = $res->json('pending_confirmation.action_token');

        // Another guest session CANNOT confirm this action
        $this->withSession(['maarto_va_guest_key' => 'intruder-session'])
            ->postJson('/voice-assistant/confirm', ['action_token' => $token, 'decision' => 'approve'])
            ->assertStatus(404);

        // Owning guest approves -> product added!
        $confirm = $this->withSession($guest)->postJson('/voice-assistant/confirm', [
            'action_token' => $token,
            'decision' => 'approve',
        ]);
        $confirm->assertOk()->assertJsonPath('status', 'executed');
        $this->assertDatabaseHas('cart_items', ['product_id' => $prod->id, 'quantity' => 2]);

        // Replaying the same token must fail (409)
        $this->withSession($guest)->postJson('/voice-assistant/confirm', [
            'action_token' => $token,
            'decision' => 'approve',
        ])->assertStatus(409);
    }

    public function test_service_booking_and_support_ticket_require_confirmation_and_preserve_context(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $cat = Category::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $svc = Service::create([
            'category_id' => $cat->id,
            'title' => 'Tap Leak Repair',
            'slug' => 'tap-leak-repair',
            'starting_price' => 349,
            'is_active' => true,
        ]);
        $tomorrow = now()->addDay()->toDateString();

        Http::fakeSequence()
            // Booking draft turn
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'prepare_service_booking', 'args' => ['service_slug' => 'tap-leak-repair', 'scheduled_date' => $tomorrow, 'scheduled_slot' => '11:00-13:00']]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Please tap Confirm Booking to submit your request.']]],
                ]],
            ])
            // Support ticket draft turn
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'submit_support_ticket', 'args' => ['category' => 'booking', 'priority' => 'normal', 'subject' => 'Need urgent help', 'message' => 'Please call me regarding my plumbing issue.']]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'I prepared a support ticket for you. Please confirm to submit.']]],
                ]],
            ]);

        // Booking draft -> no DB booking yet
        $bookDraft = $this->actingAs($user, 'web')->postJson('/voice-assistant/message', [
            'message' => "Book tap leak repair tomorrow 11 to 1",
            'language' => 'en-IN',
        ]);
        $bookDraft->assertOk()->assertJsonPath('pending_confirmation.tool_name', 'prepare_service_booking');
        $this->assertSame(0, ServiceBooking::count());

        // Confirm booking -> booking created!
        $bookConfirm = $this->actingAs($user, 'web')->postJson('/voice-assistant/confirm', [
            'action_token' => $bookDraft->json('pending_confirmation.action_token'),
            'decision' => 'approve',
        ]);
        $bookConfirm->assertOk()->assertJsonPath('status', 'executed');
        $this->assertDatabaseHas('service_bookings', ['user_id' => $user->id, 'service_id' => $svc->id, 'status' => 'pending']);

        // Support ticket draft -> no DB ticket yet
        $tktDraft = $this->actingAs($user, 'web')->postJson('/voice-assistant/message', [
            'message' => 'Connect me to human support about my booking',
            'conversation_uuid' => $bookDraft->json('conversation_uuid'),
            'language' => 'en-IN',
        ]);
        $tktDraft->assertOk()->assertJsonPath('pending_confirmation.tool_name', 'submit_support_ticket');
        $this->assertSame(0, SupportTicket::count());

        // Confirm ticket -> ticket created WITH conversation context!
        $tktConfirm = $this->actingAs($user, 'web')->postJson('/voice-assistant/confirm', [
            'action_token' => $tktDraft->json('pending_confirmation.action_token'),
            'decision' => 'approve',
        ]);
        $tktConfirm->assertOk()->assertJsonPath('status', 'executed');

        $ticket = SupportTicket::where('user_id', $user->id)->firstOrFail();
        $this->assertStringContainsString('Assistant Conversation Context', $ticket->message);
    }

    public function test_cancelling_pending_action_changes_nothing(): void
    {
        $cat = Category::create(['name' => 'Care', 'slug' => 'care', 'is_active' => true]);
        Product::create(['category_id' => $cat->id, 'title' => 'Spray', 'slug' => 'spray', 'price' => 199, 'stock_qty' => 5, 'is_active' => true]);

        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'add_to_cart', 'args' => ['product_slug' => 'spray', 'quantity' => 1]]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Confirm to add Spray.']]],
                ]],
            ]);

        $guest = ['maarto_va_guest_key' => 'guest-cancel-test'];
        $res = $this->withSession($guest)->postJson('/voice-assistant/message', ['message' => 'Add spray', 'language' => 'en-IN']);
        $token = $res->json('pending_confirmation.action_token');

        $cancel = $this->withSession($guest)->postJson('/voice-assistant/confirm', ['action_token' => $token, 'decision' => 'cancel']);
        $cancel->assertOk()->assertJsonPath('status', 'cancelled');

        $this->assertSame('cancelled', AiPendingAction::where('token', $token)->value('status'));
        $this->assertSame(0, Cart::count());
    }
}
