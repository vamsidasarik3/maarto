<?php

namespace Tests\Feature;

use App\Models\AiLiveSession;
use App\Models\Category;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.live.enabled' => true,
            'voice_assistant.live.require_auth' => false,
            'voice_assistant.live.auto_fallback_to_pipeline' => true,
            'voice_assistant.gemini.api_key' => 'master-secret-live-key-99999',
            'voice_assistant.gemini.live_model' => 'gemini-live-1',
            'voice_assistant.quotas.global_daily_requests' => 100,
            'voice_assistant.quotas.per_actor_daily_requests' => 50,
        ]);
    }

    public function test_config_exposes_live_capabilities_without_secret(): void
    {
        $res = $this->getJson('/voice-assistant/config');

        $res->assertOk()
            ->assertJsonPath('live.enabled', true)
            ->assertJsonPath('live.model', 'gemini-live-1')
            ->assertJsonPath('live.auto_fallback_to_pipeline', true);

        $this->assertStringNotContainsString('master-secret-live-key-99999', $res->getContent());
    }

    public function test_create_live_session_mints_constrained_ephemeral_token_without_exposing_api_key(): void
    {
        Http::fake([
            '*/auth_tokens' => Http::response([
                'name' => 'auth_tokens/ephemeral-test-token-abc',
            ], 200),
        ]);

        $res = $this->postJson('/voice-assistant/live/session', [
            'language' => 'hi-IN',
            'page_context' => ['path' => '/browse', 'city' => 'Hyderabad'],
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model', 'gemini-live-1')
            ->assertJsonPath('access_token', 'auth_tokens/ephemeral-test-token-abc')
            ->assertJsonPath('resumed', false)
            ->assertJsonStructure([
                'conversation_uuid',
                'live_session_uuid',
                'ws_url',
                'access_token',
                'setup',
                'new_session_expires_at',
                'expires_at',
                'silence_warning_seconds',
                'silence_disconnect_seconds',
                'max_reconnect_attempts',
            ]);

        $this->assertStringContainsString('BidiGenerateContentConstrained', (string) $res->json('ws_url'));
        $this->assertStringNotContainsString('master-secret-live-key-99999', $res->getContent());

        // Verify server-side constraint payload sent to Gemini /auth_tokens
        Http::assertSent(function ($request) {
            $data = $request->data();
            return str_ends_with($request->url(), '/auth_tokens')
                && $request->hasHeader('x-goog-api-key', 'master-secret-live-key-99999')
                && ($data['uses'] ?? null) === 1
                && isset($data['expireTime'], $data['newSessionExpireTime'], $data['bidiGenerateContentSetup'])
                && ($data['bidiGenerateContentSetup']['model'] ?? null) === 'models/gemini-live-1'
                && ($data['bidiGenerateContentSetup']['generationConfig']['responseModalities'] ?? null) === ['AUDIO'];
        });

        $this->assertDatabaseHas('ai_usage_logs', ['operation' => 'live_token', 'status' => 'ok']);
    }

    public function test_missing_api_key_signals_fallback_to_pipeline(): void
    {
        config(['voice_assistant.gemini.api_key' => '']);

        $res = $this->postJson('/voice-assistant/live/session', ['language' => 'en-IN']);

        $res->assertStatus(503)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error_code', 'not_configured')
            ->assertJsonPath('fallback_to_pipeline', true);
    }

    public function test_live_rate_limit_returns_429_with_fallback_flag(): void
    {
        Http::fake([
            '*/auth_tokens' => Http::response(['error' => ['message' => 'Too many sessions']], 429, ['Retry-After' => '30']),
        ]);

        $res = $this->postJson('/voice-assistant/live/session', ['language' => 'en-IN']);

        $res->assertStatus(429)
            ->assertJsonPath('error_code', 'rate_limited')
            ->assertJsonPath('fallback_to_pipeline', true)
            ->assertHeader('Retry-After', '30');
    }

    public function test_live_require_auth_blocks_guests_with_fallback(): void
    {
        config(['voice_assistant.live.require_auth' => true]);

        $res = $this->postJson('/voice-assistant/live/session', ['language' => 'en-IN']);

        $res->assertStatus(401)
            ->assertJsonPath('error_code', 'auth_required')
            ->assertJsonPath('fallback_to_pipeline', true);
    }

    public function test_session_ownership_prevents_cross_user_resumption_and_tool_execution(): void
    {
        $userA = User::factory()->create(['status' => 'active']);
        $userB = User::factory()->create(['status' => 'active']);

        Http::fake([
            '*/auth_tokens' => Http::response(['name' => 'auth_tokens/tok-1'], 200),
        ]);

        $startA = $this->actingAs($userA, 'web')->postJson('/voice-assistant/live/session', [
            'language' => 'en-IN',
        ]);
        $startA->assertOk();
        $liveUuidA = $startA->json('live_session_uuid');

        // Store a resumption handle for User A
        $this->actingAs($userA, 'web')->postJson('/voice-assistant/live/state', [
            'live_session_uuid' => $liveUuidA,
            'status' => 'active',
            'resumption_handle' => 'handle-secret-user-a',
            'user_transcript' => 'Find AC services',
            'assistant_transcript' => 'Checking Maarto for AC services now.',
            'metrics' => [
                'speech_detect_ms' => 140,
                'ai_response_ms' => 420,
                'audio_playback_ms' => 35,
            ],
        ])->assertOk();

        // User B must NOT be able to execute tools, update state, end session, or resume User A's handle
        $this->actingAs($userB, 'web')->postJson('/voice-assistant/live/tool', [
            'live_session_uuid' => $liveUuidA,
            'tool_name' => 'search_catalog',
            'args' => ['query' => 'AC'],
        ])->assertStatus(403);

        $this->actingAs($userB, 'web')->deleteJson("/voice-assistant/live/session/{$liveUuidA}")
            ->assertStatus(404);

        $startB = $this->actingAs($userB, 'web')->postJson('/voice-assistant/live/session', [
            'resume_session_uuid' => $liveUuidA,
            'language' => 'en-IN',
        ]);
        $startB->assertOk()->assertJsonPath('resumed', false);

        // User A CAN resume with their saved handle
        $resumeA = $this->actingAs($userA, 'web')->postJson('/voice-assistant/live/session', [
            'resume_session_uuid' => $liveUuidA,
            'language' => 'en-IN',
        ]);
        $resumeA->assertOk()->assertJsonPath('resumed', true);

        // Verify real transcripts and metrics were persisted
        $this->assertDatabaseHas('ai_messages', ['role' => 'user', 'content' => 'Find AC services']);
        $this->assertDatabaseHas('ai_messages', ['role' => 'assistant', 'content' => 'Checking Maarto for AC services now.']);
        $metrics = AiLiveSession::where('uuid', $liveUuidA)->value('metrics');
        $this->assertSame(420, (int) ($metrics['latest']['ai_response_ms'] ?? 0));

        // Cleanup clears handle
        $this->actingAs($userA, 'web')->deleteJson("/voice-assistant/live/session/{$resumeA->json('live_session_uuid')}")
            ->assertOk();
        $closed = AiLiveSession::where('uuid', $resumeA->json('live_session_uuid'))->first();
        $this->assertSame('closed', $closed->status);
        $this->assertNull($closed->resumption_handle);
    }

    public function test_live_tool_execution_queries_catalog_and_logs_telemetry(): void
    {
        $cat = Category::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        Service::create([
            'category_id' => $cat->id,
            'title' => 'Deep Kitchen Cleaning',
            'slug' => 'deep-kitchen-cleaning',
            'starting_price' => 899,
            'duration_minutes' => 90,
            'is_active' => true,
        ]);

        Http::fake([
            '*/auth_tokens' => Http::response(['name' => 'auth_tokens/tok-tool'], 200),
        ]);

        $guest = ['maarto_va_guest_key' => 'guest-live-tool'];
        $start = $this->withSession($guest)->postJson('/voice-assistant/live/session', ['language' => 'te-IN']);
        $start->assertOk();

        $toolRes = $this->withSession($guest)->postJson('/voice-assistant/live/tool', [
            'live_session_uuid' => $start->json('live_session_uuid'),
            'tool_name' => 'search_catalog',
            'args' => ['query' => 'Kitchen', 'type' => 'services'],
        ]);

        $toolRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.found', true)
            ->assertJsonPath('cards.0.title', 'Deep Kitchen Cleaning');

        $this->assertDatabaseHas('ai_usage_logs', ['operation' => 'live_tool', 'status' => 'ok', 'tool_calls_count' => 1]);
    }
}
