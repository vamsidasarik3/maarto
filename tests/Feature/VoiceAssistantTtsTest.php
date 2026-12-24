<?php

namespace Tests\Feature;

use App\Services\VoiceAssistant\Providers\GeminiTtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantTtsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.tts.enabled' => true,
            'voice_assistant.tts.engine' => 'hybrid',
            'voice_assistant.tts.model' => 'gemini-2.5-flash-preview-tts',
            'voice_assistant.tts.voice_name' => 'Kore',
            'voice_assistant.tts.max_chars' => 600,
            'voice_assistant.gemini.api_key' => 'test-secret-tts-key-98765',
            'voice_assistant.quotas.global_daily_requests' => 100,
            'voice_assistant.quotas.per_actor_daily_requests' => 50,
        ]);
    }

    public function test_tts_endpoint_returns_valid_wav_audio_for_telugu_hindi_and_english(): void
    {
        $fakePcm = str_repeat("\x10\x00\xF0\xFF", 120); // 480 bytes 16-bit PCM

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                                'data' => base64_encode($fakePcm),
                            ],
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 64],
            ], 200),
        ]);

        foreach ([
            ['en-IN', 'Hello! How can I help you today?'],
            ['hi-IN', 'नमस्ते! मैं आपकी कैसे मदद कर सकता हूँ?'],
            ['te-IN', 'నమస్కారం! నేను మీకు ఎలా సహాయం చేయగలను?'],
        ] as [$expectedLang, $text]) {
            $resp = $this->postJson('/voice-assistant/tts', [
                'text' => $text,
                'language' => 'auto',
            ]);

            $resp->assertOk();
            $resp->assertHeader('Content-Type', 'audio/wav');
            $resp->assertHeader('X-Maarto-TTS-Lang', $expectedLang);

            $bytes = $resp->getContent();
            $this->assertSame('RIFF', substr($bytes, 0, 4));
            $this->assertSame('WAVE', substr($bytes, 8, 4));
            $this->assertSame(44 + strlen($fakePcm), strlen($bytes));
            $this->assertStringNotContainsString('test-secret-tts-key-98765', $bytes);
        }

        $this->assertDatabaseHas('ai_usage_logs', ['operation' => 'tts', 'status' => 'ok']);
    }

    public function test_tts_endpoint_handles_missing_key_and_rate_limit(): void
    {
        config(['voice_assistant.gemini.api_key' => '']);

        $missing = $this->postJson('/voice-assistant/tts', ['text' => 'Hello', 'language' => 'en-IN']);
        $missing->assertStatus(503)->assertJsonPath('error_code', 'not_configured');

        config(['voice_assistant.gemini.api_key' => 'test-secret-tts-key-98765']);
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429, ['Retry-After' => '25']),
        ]);

        $limited = $this->postJson('/voice-assistant/tts', ['text' => 'Hello', 'language' => 'en-IN']);
        $limited->assertStatus(429)
            ->assertJsonPath('error_code', 'rate_limited')
            ->assertHeader('Retry-After', '25');
    }

    public function test_tts_sanitizes_markdown_and_urls_and_validates_length(): void
    {
        $service = app(GeminiTtsService::class);
        $clean = $service->sanitizeForSpeech('**Hello**! Check https://maarto.in/services *now* #sale');
        $this->assertSame('Hello ! Check now sale', $clean);

        $tooLong = $this->postJson('/voice-assistant/tts', [
            'text' => str_repeat('a', 605),
            'language' => 'en-IN',
        ]);
        $tooLong->assertStatus(422);
    }

    public function test_widget_exposes_tts_endpoint_without_exposing_key_or_text_inputs(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('data-tts-url=', false);
        $response->assertSee('data-tts-engine="hybrid"', false);
        $response->assertDontSee('test-secret-tts-key-98765');
        $response->assertDontSee('id="mvTextInput"', false);
        $response->assertDontSee('id="mvMessages"', false);
    }
}
