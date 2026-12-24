<?php

namespace App\Console\Commands;

use App\Contracts\VoiceAssistant\AiProviderInterface;
use Illuminate\Console\Command;

class TestGeminiConnectionCommand extends Command
{
    protected $signature = 'gemini:test {--prompt=Reply with: Maarto Gemini connection OK. : Minimal test prompt to send}';

    protected $description = 'Developer-only local connectivity test for the configured Google Gemini API key and model.';

    public function handle(AiProviderInterface $provider): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('This diagnostic command is restricted to local/testing environments.');

            return self::FAILURE;
        }

        $model = $provider->model();
        $this->line("Provider: {$provider->name()}");
        $this->line("Model:    {$model}");

        if (! $provider->isConfigured()) {
            $this->error('Status:   NOT CONFIGURED');
            $this->warn('GEMINI_API_KEY is missing or empty in .env. Paste your Google AI Studio key into .env and run: php artisan config:clear');

            return self::FAILURE;
        }

        $this->line('API Key:  [CONFIGURED — hidden]');
        $this->line('Sending minimal connectivity test request...');

        $result = $provider->generateTurn(
            'You are a connectivity test assistant. Reply briefly in plain text.',
            [['role' => 'user', 'parts' => [['text' => (string) $this->option('prompt')]]]]
        );

        if (! $result['ok']) {
            $this->error('Status:   FAILED (' . ($result['error_status'] ?? 'error') . ')');
            $this->line('Code:     ' . ($result['error_code'] ?? 'UNKNOWN'));
            $this->line('Latency:  ' . $result['latency_ms'] . ' ms');
            $this->warn('Message:  ' . ($result['error_message'] ?? 'No details returned.'));

            return self::FAILURE;
        }

        $this->info('Status:   CONNECTED');
        $this->line('Latency:  ' . $result['latency_ms'] . ' ms');
        $this->line('Tokens:   in=' . $result['input_tokens'] . ' / out=' . $result['output_tokens']);
        $this->line('Response: ' . mb_substr((string) ($result['text'] ?? ''), 0, 200));

        return self::SUCCESS;
    }
}
