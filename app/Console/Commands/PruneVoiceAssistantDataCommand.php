<?php

namespace App\Console\Commands;

use App\Models\AiConversation;
use App\Models\AiLiveSession;
use App\Models\AiPendingAction;
use App\Models\AiUsageLog;
use Illuminate\Console\Command;

class PruneVoiceAssistantDataCommand extends Command
{
    protected $signature = 'voice-assistant:prune {--days=30 : Retain logs and closed conversations for this many days}';

    protected $description = 'Prune expired pending actions, stale guest voice conversations, and old usage logs.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $expiredActions = AiPendingAction::query()
            ->where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        $deletedActions = AiPendingAction::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $deletedConvos = AiConversation::query()
            ->where('status', 'closed')
            ->where('updated_at', '<', $cutoff)
            ->delete();

        $deletedLive = AiLiveSession::query()
            ->whereIn('status', ['closed', 'expired', 'failed'])
            ->where('updated_at', '<', $cutoff)
            ->delete();

        $deletedLogs = AiUsageLog::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned: {$expiredActions} expired actions marked, {$deletedActions} actions, {$deletedConvos} closed conversations, {$deletedLive} live sessions, {$deletedLogs} usage logs deleted.");

        return self::SUCCESS;
    }
}
