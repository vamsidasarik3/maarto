<?php

namespace Tests\Feature;

use App\Contracts\VoiceAssistant\AiProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoiceAssistantStreamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'test-stream-secret-key',
            'voice_assistant.stt.silence_timeout_ms' => 1200,
            'voice_assistant.quotas.global_daily_requests' => 100,
            'voice_assistant.quotas.per_actor_daily_requests' => 50,
        ]);
    }

    public function test_stream_endpoint_emits_meta_sentences_and_done_events(): void
    {
        $mock = new class implements AiProviderInterface {
            public function name(): string { return 'gemini'; }
            public function model(): string { return 'gemini-2.5-flash'; }
            public function isConfigured(): bool { return true; }
            public function generateTurn(string $sys, array $contents, array $tools = []): array {
                return ['ok' => true, 'text' => 'Hello! Welcome to Maarto.', 'tool_calls' => [], 'raw_model_content' => null, 'input_tokens' => 20, 'output_tokens' => 8, 'latency_ms' => 50, 'error_status' => null, 'error_code' => null, 'error_message' => null, 'retry_after' => null];
            }
            public function streamTurn(string $sys, array $contents, array $tools, callable $onTextChunk): array {
                $onTextChunk('Hello there! ');
                $onTextChunk('How can I help you with Maarto today?');
                return ['ok' => true, 'text' => 'Hello there! How can I help you with Maarto today?', 'tool_calls' => [], 'raw_model_content' => ['role' => 'model', 'parts' => [['text' => 'Hello there! How can I help you with Maarto today?']]], 'input_tokens' => 25, 'output_tokens' => 12, 'latency_ms' => 110, 'ttft_ms' => 45, 'error_status' => null, 'error_code' => null, 'error_message' => null, 'retry_after' => null];
            }
            public function transcribeAudio(string $b, string $m, string $l = 'auto'): array {
                return ['ok' => false, 'text' => null, 'detected_language' => null, 'input_tokens' => 0, 'output_tokens' => 0, 'latency_ms' => 0, 'error_status' => 'error', 'error_code' => 'NA', 'error_message' => 'NA', 'retry_after' => null];
            }
        };

        $this->app->instance(AiProviderInterface::class, $mock);

        $response = $this->post('/voice-assistant/stream', [
            'message' => 'Hi Maarto',
            'language' => 'auto',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringContainsString('event: meta', $content);
        $this->assertStringContainsString('event: sentence', $content);
        $this->assertStringContainsString('Hello there!', $content);
        $this->assertStringContainsString('How can I help you with Maarto today?', $content);
        $this->assertStringContainsString('event: done', $content);
        $this->assertStringContainsString('"ttft_ms":45', $content);
        $this->assertStringNotContainsString('test-stream-secret-key', $content);
    }

    public function test_widget_passes_stream_url_and_1200ms_silence_timeout(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('data-stream-url=', false);
        $response->assertSee('data-silence-ms="1200"', false);
        $response->assertSee('assets/js/voice-assistant/orchestrator.js', false);
    }
}
