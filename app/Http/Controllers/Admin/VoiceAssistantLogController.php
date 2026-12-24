<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiLiveSession;
use App\Models\AiUsageLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VoiceAssistantLogController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->startOfDay();
        $week = now()->subDays(7);

        $globalDailyLimit = max(1, (int) config('voice_assistant.quotas.global_daily_requests', 1200));
        $actorDailyLimit = max(1, (int) config('voice_assistant.quotas.per_actor_daily_requests', 80));

        $todayBillableCount = AiUsageLog::query()
            ->where('created_at', '>=', $today)
            ->whereIn('status', ['ok', 'rate_limited', 'error'])
            ->where('operation', '!=', 'client_event')
            ->count();

        $stats = [
            'today_requests' => $todayBillableCount,
            'global_daily_limit' => $globalDailyLimit,
            'actor_daily_limit' => $actorDailyLimit,
            'quota_pct' => min(100, round(($todayBillableCount / $globalDailyLimit) * 100, 1)),
            'week_requests' => AiUsageLog::where('created_at', '>=', $week)->where('operation', '!=', 'client_event')->count(),
            'week_input_tokens' => (int) AiUsageLog::where('created_at', '>=', $week)->sum('input_tokens'),
            'week_output_tokens' => (int) AiUsageLog::where('created_at', '>=', $week)->sum('output_tokens'),
            'week_errors' => AiUsageLog::where('created_at', '>=', $week)->where('status', 'error')->count(),
            'week_rate_limits' => AiUsageLog::where('created_at', '>=', $week)->where('status', 'rate_limited')->count(),
            'week_stt_failures' => AiUsageLog::where('created_at', '>=', $week)->where('operation', 'client_event')->where('error_code', 'STT_FAILED')->count(),
            'week_tool_failures' => AiUsageLog::where('created_at', '>=', $week)->where('operation', 'live_tool')->where('status', 'error')->count(),
            'active_conversations' => AiConversation::where('status', 'active')->count(),
            'live_sessions_week' => AiLiveSession::where('created_at', '>=', $week)->count(),
            'avg_latency_ms' => (int) round((float) AiUsageLog::where('created_at', '>=', $week)->where('status', 'ok')->where('latency_ms', '>', 0)->avg('latency_ms')),
        ];

        // Estimated paid-tier cost equivalent (gemini-3.8-flash intro rate: $0.75/1M in, $3.75/1M out)
        $stats['estimated_cost_usd_7d'] = round(
            ($stats['week_input_tokens'] / 1_000_000) * 0.75 +
            ($stats['week_output_tokens'] / 1_000_000) * 3.75,
            4
        );

        // Privacy-safe log query: never exposes private conversation transcripts
        $logsQuery = AiUsageLog::query()
            ->select(['id', 'user_id', 'provider', 'model', 'operation', 'input_tokens', 'output_tokens', 'latency_ms', 'tool_calls_count', 'status', 'error_code', 'created_at'])
            ->latest('id');

        if ($status = $request->input('status')) {
            $logsQuery->where('status', $status);
        }
        if ($operation = $request->input('operation')) {
            $logsQuery->where('operation', $operation);
        }

        $logs = $logsQuery->paginate(25)->withQueryString();

        $liveSessions = AiLiveSession::query()
            ->select(['id', 'uuid', 'user_id', 'model', 'language', 'status', 'reconnect_count', 'metrics', 'created_at', 'ended_at'])
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.voice-assistant.index', compact('stats', 'logs', 'liveSessions'));
    }
}
