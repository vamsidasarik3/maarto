<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\Category;
use App\Models\Service;
use App\Models\User;
use App\Services\VoiceAssistant\ActionPayloadValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantCoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'test-secret-gemini-key-12345',
            'voice_assistant.gemini.text_model' => 'gemini-3.8-flash',
            'voice_assistant.gemini.audio_model' => 'gemini-3.8-flash',
            'voice_assistant.quotas.global_daily_requests' => 100,
            'voice_assistant.quotas.per_actor_daily_requests' => 50,
        ]);
    }

    public function test_widget_renders_on_homepage_without_leaking_api_key(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('id="maartoVoiceRoot"', false);
        $response->assertSee('id="mvCharacterBtn"', false);
        $response->assertSee('id="mvCanvasWrap"', false);

        // Ensure chatbot chrome has been completely removed from the DOM (not CSS-hidden)
        foreach ([
            'id="mvLauncherBtn"',
            'id="mvPanel"',
            'id="mvMessages"',
            'id="mvComposerForm"',
            'id="mvTextInput"',
            'id="mvSendBtn"',
            'id="mvModeBtn"',
            'id="mvMuteBtn"',
            'id="mvClearBtn"',
            'Ready to listen',
            'Ask Maarto',
        ] as $removed) {
            $response->assertDontSee($removed, false);
        }

        $response->assertDontSee('test-secret-gemini-key-12345');
    }

    public function test_config_endpoint_returns_supported_languages_and_no_secret(): void
    {
        $response = $this->getJson('/voice-assistant/config');

        $response->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('configured', true)
            ->assertJsonPath('mode', 'pipeline');

        $codes = collect($response->json('languages'))->pluck('code')->all();
        $this->assertEquals(['auto', 'en-IN', 'hi-IN', 'te-IN'], $codes);
        $this->assertStringNotContainsString('test-secret-gemini-key-12345', $response->getContent());
    }

    public function test_missing_api_key_returns_503_with_localized_messages(): void
    {
        config(['voice_assistant.gemini.api_key' => '']);

        $en = $this->postJson('/voice-assistant/message', [
            'message' => 'Hello',
            'language' => 'en-IN',
        ]);
        $en->assertStatus(503)->assertJsonPath('error_code', 'not_configured');
        $this->assertStringContainsString('GEMINI_API_KEY', (string) $en->json('message'));

        $hi = $this->postJson('/voice-assistant/message', [
            'message' => 'नमस्ते',
            'language' => 'hi-IN',
        ]);
        $hi->assertStatus(503)->assertJsonPath('speak_lang', 'hi-IN');

        $te = $this->postJson('/voice-assistant/message', [
            'message' => 'నమస్కారం',
            'language' => 'te-IN',
        ]);
        $te->assertStatus(503)->assertJsonPath('speak_lang', 'te-IN');

        $this->assertDatabaseHas('ai_usage_logs', ['status' => 'not_configured', 'error_code' => 'MISSING_API_KEY']);
    }

    public function test_english_hindi_and_telugu_conversations_preserve_context(): void
    {
        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Hello! How can I help you with Maarto services today?']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 14],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'जी हाँ, आप अपनी पिछली बुकिंग या रिफंड पॉलिसी के बारे में पूछ सकते हैं।']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 20],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'తప్పకుండా! నేను మీకు Maarto సేవలను కనుగొనడంలో సహాయం చేస్తాను.']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 110, 'candidatesTokenCount' => 18],
            ]);

        $guestSession = ['maarto_va_guest_key' => 'guest-multilang-test'];

        $r1 = $this->withSession($guestSession)->postJson('/voice-assistant/message', [
            'message' => 'Hi Maarto',
            'language' => 'en-IN',
            'page_context' => ['path' => '/', 'city' => 'Hyderabad'],
        ]);
        $r1->assertOk()->assertJsonPath('ok', true)->assertJsonPath('speak_lang', 'en-IN');
        $uuid = $r1->json('conversation_uuid');

        $r2 = $this->withSession($guestSession)->postJson('/voice-assistant/message', [
            'message' => 'क्या आप हिंदी में बात कर सकते हैं?',
            'conversation_uuid' => $uuid,
            'language' => 'auto',
        ]);
        $r2->assertOk()->assertJsonPath('conversation_uuid', $uuid)->assertJsonPath('speak_lang', 'hi-IN');

        $r3 = $this->withSession($guestSession)->postJson('/voice-assistant/message', [
            'message' => 'తెలుగులో కూడా సహాయం చేస్తారా?',
            'conversation_uuid' => $uuid,
            'language' => 'auto',
        ]);
        $r3->assertOk()->assertJsonPath('conversation_uuid', $uuid)->assertJsonPath('speak_lang', 'te-IN');

        // Verify conversation context was forwarded in follow-up requests
        Http::assertSentCount(3);
        $recorded = Http::recorded();
        $thirdPayload = $recorded[2][0]->data();
        $this->assertGreaterThanOrEqual(5, count($thirdPayload['contents']));
        $this->assertDatabaseHas('ai_conversations', ['uuid' => $uuid, 'message_count' => 6]);
    }

    public function test_function_calling_searches_live_catalog_and_returns_cards(): void
    {
        $category = Category::create([
            'name' => 'Appliance Repair',
            'slug' => 'appliance-repair',
            'is_active' => true,
        ]);
        Service::create([
            'category_id' => $category->id,
            'title' => 'AC Foam Jet Service',
            'slug' => 'ac-foam-jet-service',
            'starting_price' => 599,
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [[
                            'functionCall' => [
                                'name' => 'search_catalog',
                                'args' => ['query' => 'AC', 'type' => 'services'],
                            ],
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 90, 'candidatesTokenCount' => 15],
            ])
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [['text' => 'We have AC Foam Jet Service starting from ₹599.']],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 140, 'candidatesTokenCount' => 16],
            ]);

        $response = $this->postJson('/voice-assistant/message', [
            'message' => 'Find AC repair services',
            'language' => 'en-IN',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('meta.tool_calls', 1)
            ->assertJsonPath('cards.0.title', 'AC Foam Jet Service')
            ->assertJsonPath('cards.0.url', '/services/ac-foam-jet-service');
    }

    public function test_handles_gemini_429_rate_limit_gracefully(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429, ['Retry-After' => '20']),
        ]);

        $response = $this->postJson('/voice-assistant/message', [
            'message' => 'Hello',
            'language' => 'en-IN',
        ]);

        $response->assertStatus(429)
            ->assertJsonPath('error_code', 'rate_limited')
            ->assertHeader('Retry-After', '20');

        $this->assertDatabaseHas('ai_usage_logs', ['status' => 'rate_limited', 'error_code' => 'HTTP_429']);
    }

    public function test_handles_gemini_timeout_gracefully(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $response = $this->postJson('/voice-assistant/message', [
            'message' => 'Hello',
            'language' => 'en-IN',
        ]);

        $response->assertStatus(504)->assertJsonPath('error_code', 'timeout');
        $this->assertDatabaseHas('ai_usage_logs', ['status' => 'timeout', 'error_code' => 'CONNECTION_TIMEOUT']);
    }

    public function test_enforces_daily_actor_quota(): void
    {
        config(['voice_assistant.quotas.per_actor_daily_requests' => 1]);

        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'First reply']]],
                ]],
            ], 200),
        ]);

        $guestSession = ['maarto_va_guest_key' => 'guest-quota-test'];

        $first = $this->withSession($guestSession)->postJson('/voice-assistant/message', ['message' => 'One', 'language' => 'en-IN']);
        $first->assertOk();

        $second = $this->withSession($guestSession)->postJson('/voice-assistant/message', ['message' => 'Two', 'language' => 'en-IN']);
        $second->assertStatus(429)->assertJsonPath('error_code', 'quota_blocked');
    }

    public function test_audio_transcription_fallback_works_without_saving_file(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'రిఫండ్ పాలసీ చెప్పండి']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 12],
            ], 200),
        ]);

        $audio = UploadedFile::fake()->create('clip.webm', 12, 'audio/webm');
        // Minimal EBML/WebM magic header bytes so finfo recognizes it as WebM
        file_put_contents($audio->getRealPath(), "\x1A\x45\xDF\xA3\x93\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02");

        $response = $this->postJson('/voice-assistant/audio', [
            'audio' => $audio,
            'language' => 'te-IN',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('transcript', 'రిఫండ్ పాలసీ చెప్పండి')
            ->assertJsonPath('detected_language', 'te-IN');

        $this->assertDatabaseHas('ai_usage_logs', ['operation' => 'audio_transcribe', 'status' => 'ok']);
    }

    public function test_action_validator_blocks_unsafe_and_external_urls(): void
    {
        $validator = new ActionPayloadValidator();
        $clean = $validator->sanitize([
            ['type' => 'navigate', 'url' => '/browse?type=services', 'label' => 'Services'],
            ['type' => 'navigate', 'url' => 'javascript:alert(1)', 'label' => 'Bad'],
            ['type' => 'navigate', 'url' => 'https://evil.example/phish', 'label' => 'External'],
            ['type' => 'navigate', 'url' => '//evil.example/x', 'label' => 'Proto-relative'],
            ['type' => 'exec_js', 'code' => 'alert(1)'],
            ['type' => 'fill_search', 'query' => 'AC repair'],
        ]);

        $this->assertCount(2, $clean);
        $this->assertSame('/browse?type=services', $clean[0]['url']);
        $this->assertSame('fill_search', $clean[1]['type']);
    }

    public function test_conversation_ownership_isolation_and_clear(): void
    {
        $userA = User::factory()->create(['status' => 'active']);
        $userB = User::factory()->create(['status' => 'active']);

        $start = $this->actingAs($userA, 'web')->postJson('/voice-assistant/conversations', [
            'language' => 'en-IN',
        ]);
        $start->assertOk();
        $uuid = $start->json('conversation_uuid');

        // User B must not access or delete User A's conversation
        $this->actingAs($userB, 'web')->getJson("/voice-assistant/conversations/{$uuid}")->assertNotFound();
        $this->actingAs($userB, 'web')->deleteJson("/voice-assistant/conversations/{$uuid}")->assertNotFound();

        // User A can clear their own conversation
        $this->actingAs($userA, 'web')->deleteJson("/voice-assistant/conversations/{$uuid}")->assertOk();
        $this->assertSame('closed', AiConversation::where('uuid', $uuid)->value('status'));
    }
}
