<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AiConversation;
use App\Models\AiLiveSession;
use App\Models\AiMessage;
use App\Models\AiPendingAction;
use App\Models\AiUsageLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\SettingsService;
use App\Services\VoiceAssistant\LanguageResolver;
use App\Services\VoiceAssistant\MaartoToolRegistry;
use App\Services\VoiceAssistant\Tools\OpenPageTool;
use Database\Seeders\KnowledgeBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class VoiceAssistantFullAuditTest extends TestCase
{
    use RefreshDatabase;

    private MaartoToolRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'audit-secret-key-xyz',
            'voice_assistant.quotas.global_daily_requests' => 50,
            'voice_assistant.quotas.per_actor_daily_requests' => 10,
        ]);

        $this->seed(KnowledgeBaseSeeder::class);
        Setting::firstOrCreate(['key' => 'support_email'], ['value' => 'support@maarto.test', 'type' => 'string', 'group' => 'general']);
        Setting::firstOrCreate(['key' => 'support_phone'], ['value' => '+91 90000 11111', 'type' => 'string', 'group' => 'general']);
        app(SettingsService::class)->clearCache();

        $this->registry = app(MaartoToolRegistry::class);
    }

    public function test_multilingual_script_resolution_covers_english_hindi_telugu_and_mixed(): void
    {
        $resolver = app(LanguageResolver::class);

        $cases = [
            ['auto', 'Find AC repair services under 1000', 'en-IN'],
            ['auto', 'मुझे एसी रिपेयर सेवा चाहिए', 'hi-IN'],
            ['auto', 'నాకు AC రిపేర్ సేవ కావాలి', 'te-IN'],
            ['auto', 'Bhaiya washing machine 20000 ke under दिखाओ', 'hi-IN'],
            ['auto', 'Hyderabad lo best electrician చూపించు', 'te-IN'],
            ['hi-IN', 'Show my cart', 'hi-IN'],
            ['te-IN', 'Refund policy', 'te-IN'],
            ['en-IN', 'రిఫండ్ పాలసీ', 'en-IN'],
            ['unknown-lang', 'Hello', 'en-IN'],
        ];

        foreach ($cases as [$pref, $text, $expected]) {
            $this->assertSame($expected, $resolver->resolveEffectiveLanguage($pref, $text), "Failed for [{$pref}] {$text}");
        }
    }

    public function test_client_event_telemetry_records_stt_failure_without_consuming_api_quota(): void
    {
        config(['voice_assistant.quotas.per_actor_daily_requests' => 1]);
        $guest = ['maarto_va_guest_key' => 'guest-client-evt'];

        $this->withSession($guest)->postJson('/voice-assistant/client-event', [
            'event' => 'stt_failed',
            'error_code' => 'no-speech',
            'transcript' => 'should be ignored',
        ])->assertOk();

        $this->assertDatabaseHas('ai_usage_logs', [
            'operation' => 'client_event',
            'status' => 'error',
            'error_code' => 'STT_FAILED',
            'error_message' => 'Browser STT error: NO_SPEECH',
        ]);

        // Ensure client_event does NOT block actor quota
        $telemetry = app(\App\Services\VoiceAssistant\AssistantTelemetryService::class);
        $this->assertTrue($telemetry->checkQuota(null, 'guest-client-evt')['allowed']);
    }

    public function test_admin_usage_dashboard_enforces_rbac_and_hides_private_transcripts(): void
    {
        $unprivileged = AdminUser::create([
            'name' => 'No Perm Admin',
            'email' => 'noperm@maarto.test',
            'password' => bcrypt('password123'),
            'status' => 'active',
        ]);
        $this->actingAs($unprivileged, 'admin')->get('/admin/voice-assistant/logs')->assertForbidden();

        $admin = AdminUser::create([
            'name' => 'Monitor Admin',
            'email' => 'monitor@maarto.test',
            'password' => bcrypt('password123'),
            'status' => 'active',
        ]);
        $perm = Permission::firstOrCreate(['name' => 'voice_assistant.view', 'guard_name' => 'admin']);
        $admin->givePermissionTo($perm);

        $convo = AiConversation::create([
            'uuid' => (string) Str::uuid(),
            'session_id' => 's1',
            'language' => 'en-IN',
            'status' => 'active',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $convo->id,
            'role' => 'user',
            'content' => 'SUPER PRIVATE CUSTOMER TEXT 778899',
        ]);
        AiUsageLog::create([
            'ai_conversation_id' => $convo->id,
            'provider' => 'gemini',
            'model' => 'gemini-3.8-flash',
            'operation' => 'chat',
            'input_tokens' => 250,
            'output_tokens' => 80,
            'latency_ms' => 610,
            'status' => 'ok',
        ]);

        $res = $this->actingAs($admin, 'admin')->get('/admin/voice-assistant/logs');
        $res->assertOk()
            ->assertSee('gemini-3.8-flash')
            ->assertSee('610 ms')
            ->assertDontSee('SUPER PRIVATE CUSTOMER TEXT 778899')
            ->assertDontSee('audit-secret-key-xyz');
    }

    public function test_expired_pending_action_and_expired_live_session_are_rejected(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $convo = AiConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'language' => 'en-IN',
            'status' => 'active',
        ]);

        $expiredAction = AiPendingAction::create([
            'token' => (string) Str::uuid(),
            'ai_conversation_id' => $convo->id,
            'user_id' => $user->id,
            'tool_name' => 'add_to_cart',
            'arguments' => ['product_id' => 1, 'quantity' => 1],
            'summary_text' => 'Expired item',
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user, 'web')->postJson('/voice-assistant/confirm', [
            'action_token' => $expiredAction->token,
            'decision' => 'approve',
        ])->assertStatus(410);

        $expiredLive = AiLiveSession::create([
            'uuid' => (string) Str::uuid(),
            'ai_conversation_id' => $convo->id,
            'user_id' => $user->id,
            'model' => 'gemini-live-1',
            'status' => 'active',
            'expires_at' => now()->subMinutes(2),
        ]);

        $this->actingAs($user, 'web')->postJson('/voice-assistant/live/tool', [
            'live_session_uuid' => $expiredLive->uuid,
            'tool_name' => 'search_products',
            'args' => ['query' => 'washer'],
        ])->assertStatus(403);
    }

    public function test_prune_command_removes_old_closed_data_and_marks_expired_actions(): void
    {
        $oldConvo = AiConversation::create([
            'uuid' => (string) Str::uuid(),
            'session_id' => 'old-s',
            'status' => 'closed',
        ]);
        \DB::table('ai_conversations')->where('id', $oldConvo->id)->update(['updated_at' => now()->subDays(40)]);

        $oldLog = AiUsageLog::create([
            'provider' => 'gemini',
            'operation' => 'chat',
            'status' => 'ok',
        ]);
        \DB::table('ai_usage_logs')->where('id', $oldLog->id)->update(['created_at' => now()->subDays(40)]);

        $stalePending = AiPendingAction::create([
            'token' => (string) Str::uuid(),
            'ai_conversation_id' => $oldConvo->id,
            'tool_name' => 'add_to_cart',
            'arguments' => [],
            'summary_text' => 'stale',
            'status' => 'pending',
            'expires_at' => now()->subHour(),
        ]);

        $this->assertSame(0, Artisan::call('voice-assistant:prune', ['--days' => 30]));
        $this->assertDatabaseMissing('ai_conversations', ['id' => $oldConvo->id]);
        $this->assertDatabaseMissing('ai_usage_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseMissing('ai_pending_actions', ['id' => $stalePending->id]);
    }

    public function test_matrix_of_realistic_tool_and_navigation_scenarios(): void
    {
        // Seed representative catalog & events
        $appliances = Category::create(['name' => 'Appliances', 'slug' => 'appliances', 'is_active' => true]);
        $washers = Category::create(['parent_id' => $appliances->id, 'name' => 'Washing Machines', 'slug' => 'washing-machines', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Samsung', 'slug' => 'samsung', 'is_active' => true]);

        Product::create([
            'category_id' => $appliances->id,
            'subcategory_id' => $washers->id,
            'brand_id' => $brand->id,
            'title' => 'Samsung 6.5kg Top Load Washer',
            'slug' => 'samsung-65kg-washer',
            'price' => 16990,
            'stock_qty' => 4,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $appliances->id,
            'subcategory_id' => $washers->id,
            'brand_id' => $brand->id,
            'title' => 'Samsung 8kg Out Of Stock Washer',
            'slug' => 'samsung-8kg-oos',
            'price' => 19500,
            'stock_qty' => 0,
            'is_active' => true,
        ]);

        $svcCat = Category::create(['name' => 'Electrical & AC', 'slug' => 'electrical-ac', 'is_active' => true]);
        Service::create(['category_id' => $svcCat->id, 'title' => 'AC Service & Gas Check', 'slug' => 'ac-service', 'starting_price' => 499, 'is_active' => true]);
        Service::create(['category_id' => $svcCat->id, 'title' => 'Home Electrician Visit', 'slug' => 'home-electrician', 'starting_price' => 249, 'is_active' => true]);

        $evtCat = EventCategory::create(['name' => 'Corporate Events', 'slug' => 'corporate-events', 'is_active' => true]);
        EventPerformer::create(['event_category_id' => $evtCat->id, 'name' => 'Live Acoustic Band', 'slug' => 'live-acoustic-band', 'starting_price' => 25000, 'is_active' => true]);

        // Product discovery edge cases
        $sp = $this->registry->getAllowed('search_products', null);
        $this->assertSame(1, $sp->execute(['query' => 'washer', 'brand' => 'Samsung', 'max_price' => 20000, 'in_stock_only' => true], null)['data']['total_matching']);
        $this->assertSame(2, $sp->execute(['query' => 'washer', 'max_price' => 20000], null)['data']['total_matching']);
        $this->assertFalse($sp->execute(['query' => 'helicopter'], null)['data']['found']);
        $this->assertArrayHasKey('error', $sp->execute(['max_price' => -50], null)['data']);

        // Service discovery edge cases
        $ss = $this->registry->getAllowed('search_services', null);
        $this->assertTrue($ss->execute(['query' => 'electrician'], null)['data']['location_missing']);
        $this->assertFalse($ss->execute(['query' => 'electrician', 'city' => 'Hyderabad'], null)['data']['location_missing']);
        $this->assertFalse($ss->execute(['query' => 'electrician'], null)['data']['service_providers_module_available']);
        $this->assertFalse($ss->execute(['query' => 'spacecraft repair'], null)['data']['found']);

        // Events discovery
        $se = $this->registry->getAllowed('search_events', null);
        $this->assertTrue($se->execute(['query' => 'band'], null)['data']['found']);
        $this->assertSame('consultation_enquiry_only', $se->execute([], null)['data']['workflow']);

        // Knowledge base coverage
        $kb = $this->registry->getAllowed('search_knowledge_base', null);
        foreach (['place order', 'book service', 'payment methods', 'cancel order', 'refund', 'support', 'track order'] as $q) {
            $this->assertTrue($kb->execute(['query' => $q], null)['data']['found'], "KB missing answer for: {$q}");
        }

        // Repeated & invalid navigation
        $nav = app(OpenPageTool::class);
        $this->assertTrue($nav->executeWithContext(['destination' => 'cart'], null, null)['data']['navigated']);
        $this->assertTrue($nav->executeWithContext(['destination' => 'cart'], null, null)['data']['navigated']);
        $this->assertFalse($nav->executeWithContext(['destination' => 'nonexistent'], null, null)['data']['navigated']);
        $this->assertFalse($nav->executeWithContext(['destination' => ''], null, null)['data']['navigated']);
    }
}
