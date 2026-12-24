<?php

namespace App\Contracts\VoiceAssistant;

use App\Models\User;

interface VoiceToolInterface
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema subset accepted by Gemini functionDeclarations.parameters.
     *
     * @return array<string, mixed>
     */
    public function parametersSchema(): array;

    /**
     * Access level: 'public' | 'customer' | 'verified_customer'.
     */
    public function accessLevel(): string;

    public function requiresConfirmation(): bool;

    /**
     * Execute the tool safely and return structured result data.
     *
     * @param  array<string, mixed>  $args
     * @return array{
     *     data: array<string, mixed>,
     *     cards?: array<int, array<string, mixed>>,
     *     actions?: array<int, array<string, mixed>>
     * }
     */
    public function execute(array $args, ?User $user): array;
}
