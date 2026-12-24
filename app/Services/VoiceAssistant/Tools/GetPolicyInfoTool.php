<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiKnowledgeEntry;
use App\Models\User;

class GetPolicyInfoTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'get_policy_info';
    }

    public function description(): string
    {
        return 'Retrieve verified Maarto policy summaries (privacy, terms, refund, cancellation) from the admin-managed knowledge base.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'topic' => [
                    'type' => 'STRING',
                    'description' => 'Policy topic: privacy, terms, refund, or cancellation.',
                    'enum' => ['privacy', 'terms', 'refund', 'cancellation'],
                ],
            ],
            'required' => ['topic'],
        ];
    }

    public function accessLevel(): string
    {
        return 'public';
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public function execute(array $args, ?User $user): array
    {
        $topic = (string) ($args['topic'] ?? 'terms');
        $entry = AiKnowledgeEntry::active()->where('category', $topic)->orderBy('sort_order')->first();

        if ($entry) {
            return [
                'data' => [
                    'title' => $entry->title,
                    'url' => $entry->source_url ?: '/terms',
                    'summary' => $entry->content,
                    'source' => 'admin_knowledge_base',
                ],
                'cards' => [
                    [
                        'type' => 'policy',
                        'title' => $entry->title,
                        'subtitle' => $entry->category_label,
                        'url' => $entry->source_url ?: '/terms',
                    ],
                ],
            ];
        }

        $fallbackUrls = [
            'privacy' => ['/privacy-policy', 'Privacy Policy'],
            'terms' => ['/terms', 'Terms & Conditions'],
            'refund' => ['/refund-policy', 'Refund & Cancellation Policy'],
            'cancellation' => ['/refund-policy', 'Refund & Cancellation Policy'],
        ];
        [$url, $title] = $fallbackUrls[$topic] ?? ['/terms', 'Terms & Conditions'];

        return [
            'data' => [
                'title' => $title,
                'url' => $url,
                'summary' => "Please view the official {$title} page for current terms.",
                'source' => 'page_link_fallback',
            ],
            'cards' => [['type' => 'policy', 'title' => $title, 'subtitle' => 'Maarto Policy', 'url' => $url]],
        ];
    }
}
