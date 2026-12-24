<?php

namespace App\Services\VoiceAssistant;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\User;

class MaartoToolRegistry
{
    /** @var array<string, VoiceToolInterface> */
    private array $tools = [];

    /**
     * @param  array<int, VoiceToolInterface>  $tools
     */
    public function __construct(array $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(VoiceToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function declarationsFor(?User $user): array
    {
        $declarations = [];

        foreach ($this->tools as $tool) {
            if (! $this->isAllowed($tool, $user)) {
                continue;
            }

            $declarations[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parametersSchema(),
            ];
        }

        return $declarations;
    }

    public function getAllowed(string $name, ?User $user): ?VoiceToolInterface
    {
        $tool = $this->tools[$name] ?? null;
        if (! $tool || ! $this->isAllowed($tool, $user)) {
            return null;
        }

        return $tool;
    }

    private function isAllowed(VoiceToolInterface $tool, ?User $user): bool
    {
        return match ($tool->accessLevel()) {
            'public' => true,
            'customer' => $user !== null && $user->isActive(),
            'verified_customer' => $user !== null
                && $user->isActive()
                && ($user->hasVerifiedEmail() || $user->hasVerifiedPhone()),
            default => false,
        };
    }
}
