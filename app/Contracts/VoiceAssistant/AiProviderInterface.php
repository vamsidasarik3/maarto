<?php

namespace App\Contracts\VoiceAssistant;

interface AiProviderInterface
{
    /**
     * Provider identifier (e.g. 'gemini').
     */
    public function name(): string;

    /**
     * Active model identifier used for text/reasoning turns.
     */
    public function model(): string;

    /**
     * Whether required server-side credentials are configured.
     */
    public function isConfigured(): bool;

    /**
     * Send a conversation turn to the AI provider.
     *
     * @param  array<int, array<string, mixed>>  $contents  Provider-agnostic conversation turns
     * @param  array<int, array<string, mixed>>  $tools     Function declarations
     * @return array{
     *     ok: bool,
     *     text: ?string,
     *     tool_calls: array<int, array{name: string, args: array<string, mixed>}>,
     *     raw_model_content: array<string, mixed>|null,
     *     input_tokens: int,
     *     output_tokens: int,
     *     latency_ms: int,
     *     error_status: ?string,
     *     error_code: ?string,
     *     error_message: ?string,
     *     retry_after: ?int
     * }
     */
    public function generateTurn(string $systemInstruction, array $contents, array $tools = []): array;

    /**
     * Transcribe an in-memory audio clip (never persisted on disk).
     *
     * @return array{
     *     ok: bool,
     *     text: ?string,
     *     detected_language: ?string,
     *     input_tokens: int,
     *     output_tokens: int,
     *     latency_ms: int,
     *     error_status: ?string,
     *     error_code: ?string,
     *     error_message: ?string,
     *     retry_after: ?int
     * }
     */
    public function transcribeAudio(string $binaryAudio, string $mimeType, string $languageHint = 'auto'): array;
}
