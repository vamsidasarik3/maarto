<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiConversation;
use App\Models\AiPendingAction;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SubmitSupportTicketTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'submit_support_ticket';
    }

    public function description(): string
    {
        return 'Prepare a Maarto Customer Support ticket (human handoff) for a signed-in verified customer when the assistant cannot resolve an issue or the customer requests human help or cancellation. Automatically attaches recent conversation context after explicit confirmation.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'category' => [
                    'type' => 'STRING',
                    'enum' => ['booking', 'order', 'wallet', 'referral', 'account', 'general'],
                ],
                'priority' => [
                    'type' => 'STRING',
                    'enum' => ['low', 'normal', 'high'],
                ],
                'subject' => [
                    'type' => 'STRING',
                    'description' => 'Short clear subject line (max 180 chars).',
                ],
                'message' => [
                    'type' => 'STRING',
                    'description' => 'Customer issue summary to send to Maarto Support.',
                ],
            ],
            'required' => ['category', 'subject', 'message'],
        ];
    }

    public function accessLevel(): string
    {
        return 'verified_customer';
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function execute(array $args, ?User $user): array
    {
        return $this->prepareDraft($args, $user, null, '');
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function prepareDraft(array $args, ?User $user, ?AiConversation $conversation, string $sessionId): array
    {
        if (! $user) {
            return ['data' => ['draft_created' => false, 'authorized' => false, 'error' => 'Please sign in and verify your account to submit a support ticket.']];
        }

        $validator = Validator::make($args, [
            'category' => ['required', 'in:booking,order,wallet,referral,account,general'],
            'priority' => ['nullable', 'in:low,normal,high'],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'message' => ['required', 'string', 'min:5', 'max:1200'],
        ]);

        if ($validator->fails()) {
            return ['data' => ['draft_created' => false, 'needs_clarification' => true, 'error' => implode(' ', $validator->errors()->all())]];
        }

        $category = (string) $args['category'];
        $priority = (string) ($args['priority'] ?? 'normal');
        $subject = trim((string) $args['subject']);
        $message = trim((string) $args['message']);

        // Preserve concise recent conversation context so human support has context
        $contextExcerpt = '';
        if ($conversation) {
            $recent = $conversation->messages()
                ->whereIn('role', ['user', 'assistant'])
                ->reorder('id', 'desc')
                ->limit(4)
                ->get(['role', 'content'])
                ->reverse();
            if ($recent->isNotEmpty()) {
                $lines = $recent->map(fn ($m) => ucfirst($m->role) . ': ' . mb_substr((string) $m->content, 0, 160))->all();
                $contextExcerpt = "\n\n--- Assistant Conversation Context ---\n" . implode("\n", $lines);
            }
        }

        $fullMessage = mb_substr($message . $contextExcerpt, 0, 1950);
        $summary = "Submit {$category} support ticket ({$priority} priority): \"{$subject}\"";

        $pending = $conversation ? AiPendingAction::create([
            'token' => (string) Str::uuid(),
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'session_id' => null,
            'tool_name' => $this->name(),
            'arguments' => [
                'category' => $category,
                'priority' => $priority,
                'subject' => $subject,
                'message' => $fullMessage,
            ],
            'summary_text' => $summary,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(5),
        ]) : null;

        return [
            'data' => [
                'draft_created' => $pending !== null,
                'requires_confirmation' => true,
                'status' => 'pending_customer_confirmation',
                'summary' => $summary,
                'note' => 'Do NOT say the support ticket is submitted yet. Ask the customer to tap Confirm & Submit Ticket.',
            ],
            'pending_confirmation' => $pending ? [
                'action_token' => $pending->token,
                'tool_name' => $pending->tool_name,
                'title' => 'Confirm Support Request',
                'summary' => $summary,
                'confirm_label' => 'Submit Ticket',
                'expires_at' => $pending->expires_at->toIso8601String(),
            ] : null,
        ];
    }
}
