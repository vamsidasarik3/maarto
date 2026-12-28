<?php

namespace App\Services\Notifications;

use App\Jobs\Integrations\SendPushNotificationJob;
use App\Jobs\Integrations\SendSmsJob;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class NotificationDispatcher
{
    /**
     * Dispatch a customer notification safely after the current DB transaction commits.
     *
     * Guarantees:
     * - Mandatory transactional in-app notifications always deliver (when template enabled).
     * - Optional marketing/promotional notifications obey the `promotions` preference.
     * - External SMS & FCM jobs obey channel & category preferences and run via queued jobs post-commit.
     * - Atomic deduplication via notification_logs.idempotency_key prevents duplicates across retries.
     * - Provider/queue failures never roll back or break the caller's business transaction.
     *
     * @param  array<string, scalar|null>  $context
     * @param  array{title?: string, message?: string, category?: string, channels?: array<int, string>, marketing?: bool, mandatory?: bool}  $options
     * @return array<string, bool>
     */
    public function dispatch(
        User $user,
        string $eventType,
        array $context = [],
        ?Model $subject = null,
        ?string $actionUrl = null,
        ?string $dedupKey = null,
        array $options = []
    ): array {
        $results = ['in_app' => false, 'sms' => false, 'fcm' => false];

        $execute = function () use ($user, $eventType, $context, $subject, $actionUrl, $dedupKey, $options, &$results): void {
            try {
                $default = NotificationTemplate::defaultCatalog()[$eventType] ?? [
                    'category' => $options['category'] ?? 'general',
                    'title' => $options['title'] ?? ucwords(str_replace('_', ' ', $eventType)),
                    'message' => $options['message'] ?? '',
                    'placeholders' => [],
                    'channels' => ['in_app'],
                ];

                $category = (string) ($options['category'] ?? $default['category'] ?? 'general');
                $isMarketing = (bool) ($options['marketing'] ?? ($category === 'promotion'));
                $channels = $options['channels'] ?? $default['channels'] ?? ['in_app'];

                $prefs = $this->normalizedPreferences($user);

                // Respect marketing opt-out across ALL channels including in-app
                if ($isMarketing && ! ($prefs['promotions'] ?? false)) {
                    return;
                }

                $safeSubjectId = $subject?->getKey();
                $safeActionUrl = $this->sanitizeActionUrl($actionUrl);
                $baseKey = $dedupKey ? mb_substr("u{$user->id}:{$eventType}:{$dedupKey}", 0, 160) : null;

                foreach ($channels as $channel) {
                    if (! in_array($channel, NotificationTemplate::CHANNELS, true)) {
                        continue;
                    }

                    $resolved = $this->resolveTemplate($eventType, $channel, $default, $context, $options);
                    if ($resolved === null) {
                        // Explicitly disabled by admin template toggle
                        continue;
                    }

                    if (! $this->isChannelAllowed($channel, $category, $prefs, $isMarketing, (bool) ($options['mandatory'] ?? ! $isMarketing))) {
                        continue;
                    }

                    $idemKey = $baseKey ? "{$channel}:{$baseKey}" : null;

                    if ($channel === 'in_app') {
                        $results['in_app'] = $this->deliverInApp(
                            $user,
                            $eventType,
                            $category,
                            $resolved['title'],
                            $resolved['message'],
                            $safeActionUrl,
                            $subject,
                            $idemKey
                        );
                    } elseif ($channel === 'sms') {
                        $results['sms'] = $this->queueSms(
                            $user,
                            $eventType,
                            $resolved['title'],
                            $resolved['message'],
                            $idemKey,
                            $safeSubjectId
                        );
                    } elseif ($channel === 'fcm') {
                        $results['fcm'] = $this->queuePush(
                            $user,
                            $eventType,
                            $category,
                            $resolved['title'],
                            $resolved['message'],
                            $safeActionUrl,
                            $idemKey
                        );
                    }
                }
            } catch (Throwable $e) {
                Log::warning('NotificationDispatcher failed safely without affecting transaction', [
                    'event_type' => $eventType,
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // Run strictly AFTER the surrounding DB transaction commits (or immediately when no transaction is open).
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($execute);
        } else {
            $execute();
        }

        return $results;
    }

    /**
     * Safely retry a previously failed external notification log (SMS or FCM).
     */
    public function retryFailedLog(NotificationLog $log): bool
    {
        if ($log->status !== 'failed' || ! in_array($log->channel, ['sms', 'fcm'], true)) {
            return false;
        }

        $user = $log->user_id ? User::find($log->user_id) : null;
        if (! $user) {
            return false;
        }

        $title = (string) ($log->title ?: ucwords(str_replace('_', ' ', $log->event_type)));
        $message = (string) ($log->message ?: '');
        if ($message === '') {
            return false;
        }

        $log->update([
            'status' => 'queued',
            'error_message' => null,
            'queued_at' => now(),
        ]);

        if ($log->channel === 'sms') {
            if (blank($user->phone)) {
                $log->update(['status' => 'failed', 'error_message' => 'Customer has no mobile number.']);

                return false;
            }
            SendSmsJob::dispatch((string) $user->phone, $message, $log->event_type, []);

            return true;
        }

        $meta = is_array($log->metadata) ? $log->metadata : [];
        SendPushNotificationJob::dispatch(
            $user->id,
            $log->event_type,
            $title,
            $message,
            ['url' => (string) ($meta['url'] ?? '')],
            null,
            $log->id
        );

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizedPreferences(User $user): array
    {
        $raw = is_array($user->notification_preferences) ? $user->notification_preferences : [];

        return [
            'orders' => (bool) ($raw['orders'] ?? true),
            'bookings' => (bool) ($raw['bookings'] ?? true),
            'events' => (bool) ($raw['events'] ?? true),
            'promotions' => (bool) ($raw['promotions'] ?? false),
            'channel_sms' => (bool) ($raw['channel_sms'] ?? true),
            'channel_push' => (bool) ($raw['channel_push'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $prefs
     */
    private function isChannelAllowed(string $channel, string $category, array $prefs, bool $isMarketing, bool $isMandatory): bool
    {
        if ($channel === 'in_app') {
            return $isMandatory || ! $isMarketing || ($prefs['promotions'] ?? false);
        }

        if ($channel === 'sms' && ! ($prefs['channel_sms'] ?? true)) {
            return false;
        }

        if ($channel === 'fcm' && ! ($prefs['channel_push'] ?? true)) {
            return false;
        }

        // Category-level preferences for external channels
        return match ($category) {
            'order', 'payment' => (bool) ($prefs['orders'] ?? true),
            'booking' => (bool) ($prefs['bookings'] ?? true),
            'event' => (bool) ($prefs['events'] ?? true),
            'promotion' => (bool) ($prefs['promotions'] ?? false),
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $default
     * @param  array<string, scalar|null>  $context
     * @param  array<string, mixed>  $options
     * @return array{title: string, message: string}|null
     */
    private function resolveTemplate(string $eventType, string $channel, array $default, array $context, array $options): ?array
    {
        if (Schema::hasTable('notification_templates')) {
            $tpl = NotificationTemplate::query()
                ->where('event_type', $eventType)
                ->where('channel', $channel)
                ->first();

            if ($tpl) {
                if (! $tpl->is_enabled) {
                    return null;
                }

                return $tpl->render($context);
            }
        }

        $title = (string) ($options['title'] ?? $default['title'] ?? $eventType);
        $message = (string) ($options['message'] ?? $default['message'] ?? '');

        return NotificationTemplate::renderStrings($title, $message, $context);
    }

    private function deliverInApp(
        User $user,
        string $eventType,
        string $category,
        string $title,
        string $message,
        ?string $actionUrl,
        ?Model $subject,
        ?string $idemKey
    ): bool {
        if (! Schema::hasTable('notifications')) {
            return false;
        }

        if ($idemKey !== null && Schema::hasTable('notification_logs')) {
            try {
                NotificationLog::create([
                    'user_id' => $user->id,
                    'channel' => 'in_app',
                    'event_type' => $eventType,
                    'idempotency_key' => $idemKey,
                    'target_masked' => 'user#' . $user->id,
                    'title' => $title,
                    'message' => $message,
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return false;
            }
        }

        $now = now();
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\' . Str::studly($eventType),
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'event_type' => $eventType,
                'category' => $category,
                'title' => $title,
                'body' => $message,
                'message' => $message, // backward compatibility for existing consumers
                'url' => $actionUrl,
                'subject_type' => $subject ? $subject->getMorphClass() : null,
                'subject_id' => $subject?->getKey(),
            ]),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return true;
    }

    private function queueSms(
        User $user,
        string $eventType,
        string $title,
        string $message,
        ?string $idemKey,
        mixed $subjectId
    ): bool {
        if (blank($user->phone)) {
            return false;
        }

        if (Schema::hasTable('notification_logs')) {
            try {
                NotificationLog::create([
                    'user_id' => $user->id,
                    'channel' => 'sms',
                    'event_type' => $eventType,
                    'idempotency_key' => $idemKey,
                    'target_masked' => $this->maskPhone((string) $user->phone),
                    'title' => $title,
                    'message' => $message,
                    'status' => 'queued',
                    'metadata' => ['subject_id' => $subjectId],
                    'queued_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return false;
            }
        }

        SendSmsJob::dispatch((string) $user->phone, $message, $eventType, []);

        return true;
    }

    private function queuePush(
        User $user,
        string $eventType,
        string $category,
        string $title,
        string $message,
        ?string $actionUrl,
        ?string $idemKey
    ): bool {
        $logId = null;

        if (Schema::hasTable('notification_logs')) {
            try {
                $log = NotificationLog::create([
                    'user_id' => $user->id,
                    'channel' => 'fcm',
                    'event_type' => $eventType,
                    'idempotency_key' => $idemKey,
                    'target_masked' => 'user#' . $user->id,
                    'title' => $title,
                    'message' => $message,
                    'status' => 'queued',
                    'metadata' => ['url' => $actionUrl, 'category' => $category],
                    'queued_at' => now(),
                ]);
                $logId = $log->id;
            } catch (UniqueConstraintViolationException) {
                return false;
            }
        }

        SendPushNotificationJob::dispatch(
            $user->id,
            $eventType,
            $title,
            $message,
            ['category' => $category, 'url' => (string) ($actionUrl ?? '')],
            null,
            $logId
        );

        return true;
    }

    private function maskPhone(string $phone): string
    {
        $clean = trim($phone);
        if (strlen($clean) <= 6) {
            return '****';
        }

        return substr($clean, 0, 3) . '****' . substr($clean, -4);
    }

    private function sanitizeActionUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return mb_substr($trimmed, 0, 255);
        }

        return null;
    }
}
