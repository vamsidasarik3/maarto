<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\User;

class ListEventCategoriesTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'list_event_categories';
    }

    public function description(): string
    {
        return 'List active Maarto event categories and sample performers. Maarto Events handles consultation enquiries (not instant ticket payments).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Optional event type or performer keyword (e.g. wedding, DJ, birthday).',
                ],
            ],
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
        $query = mb_substr(trim((string) ($args['query'] ?? '')), 0, 80);
        $like = $query !== '' ? '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%' : null;

        $catQuery = EventCategory::active()->orderBy('display_order');
        if ($like) {
            $catQuery->where('name', 'like', $like);
        }
        $categories = $catQuery->limit(6)->get(['name', 'slug']);

        $perfQuery = EventPerformer::active()->with('category:id,name')->orderBy('display_order');
        if ($like) {
            $perfQuery->where('name', 'like', $like);
        }
        $performers = $perfQuery->limit(5)->get();

        $cards = $categories->take(4)->map(fn (EventCategory $cat) => [
            'type' => 'event',
            'title' => $cat->name,
            'subtitle' => 'Event Enquiry',
            'url' => '/events/' . $cat->slug,
        ])->all();

        return [
            'data' => [
                'workflow' => 'consultation_enquiry_only',
                'categories' => $categories->map(fn ($c) => ['name' => $c->name, 'url' => '/events/' . $c->slug])->all(),
                'performers' => $performers->map(fn ($p) => [
                    'name' => $p->name,
                    'category' => $p->category?->name,
                ])->all(),
                'note' => 'Event availability and final pricing are confirmed by the Maarto Events team after enquiry submission.',
            ],
            'cards' => $cards,
        ];
    }
}
