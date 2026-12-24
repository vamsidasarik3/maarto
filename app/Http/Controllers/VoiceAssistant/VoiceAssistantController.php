<?php

namespace App\Http\Controllers\VoiceAssistant;

use App\Contracts\VoiceAssistant\AiProviderInterface;
use App\Contracts\VoiceAssistant\ConversationStoreInterface;
use App\Http\Controllers\Controller;
use App\Services\VoiceAssistant\LanguageResolver;
use App\Services\VoiceAssistant\PendingActionExecutor;
use App\Services\VoiceAssistant\Providers\GeminiTtsService;
use App\Services\VoiceAssistant\VoiceOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VoiceAssistantController extends Controller
{
    public function __construct(
        private readonly VoiceOrchestrator $orchestrator,
        private readonly ConversationStoreInterface $conversations,
        private readonly AiProviderInterface $provider,
        private readonly LanguageResolver $languages,
        private readonly PendingActionExecutor $pendingExecutor,
    ) {
    }

    public function config(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $languages = collect(config('voice_assistant.languages', []))
            ->map(fn (array $meta, string $code) => [
                'code' => $code,
                'label' => $meta['label'] ?? $code,
                'native_label' => $meta['native_label'] ?? ($meta['label'] ?? $code),
                'bcp47' => $meta['bcp47'] ?? 'en-IN',
                'note' => $meta['note'] ?? null,
            ])
            ->values()
            ->all();

        return response()->json([
            'enabled' => (bool) config('voice_assistant.enabled', true),
            'configured' => $this->provider->isConfigured(),
            'mode' => (string) config('voice_assistant.mode', 'pipeline'),
            'assistant_name' => (string) config('voice_assistant.assistant_name', 'Maarto Assistant'),
            'default_language' => (string) config('voice_assistant.default_language', 'auto'),
            'languages' => $languages,
            'audio_fallback_enabled' => (bool) config('voice_assistant.audio_fallback.enabled', true),
            'tts' => [
                'enabled' => (bool) config('voice_assistant.tts.enabled', true),
                'engine' => (string) config('voice_assistant.tts.engine', 'hybrid'),
            ],
            'max_message_chars' => (int) config('voice_assistant.context.max_message_chars', 800),
            'authenticated' => $user !== null,
            'live' => [
                'enabled' => (bool) config('voice_assistant.live.enabled', true),
                'model' => (string) config('voice_assistant.gemini.live_model', 'gemini-live-1'),
                'require_auth' => (bool) config('voice_assistant.live.require_auth', false),
                'silence_warning_seconds' => (int) config('voice_assistant.live.silence_warning_seconds', 45),
                'silence_disconnect_seconds' => (int) config('voice_assistant.live.silence_disconnect_seconds', 75),
                'max_reconnect_attempts' => (int) config('voice_assistant.live.max_reconnect_attempts', 3),
                'auto_fallback_to_pipeline' => (bool) config('voice_assistant.live.auto_fallback_to_pipeline', true),
            ],
        ]);
    }

    public function startConversation(Request $request): JsonResponse
    {
        if (! config('voice_assistant.enabled', true)) {
            return response()->json(['ok' => false, 'message' => 'Voice assistant is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'conversation_uuid' => ['nullable', 'uuid'],
            'language' => ['nullable', 'string', 'max:16'],
            'page_context' => ['nullable', 'array'],
            'page_context.path' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user('web');
        $sessionId = $this->actorSessionKey($request);
        $language = $this->languages->normalize($validated['language'] ?? 'auto');
        $route = $validated['page_context']['path'] ?? null;

        $conversation = $this->conversations->getOrCreate(
            $validated['conversation_uuid'] ?? null,
            $user,
            $sessionId,
            $language,
            $route
        );

        return response()->json([
            'ok' => true,
            'conversation_uuid' => $conversation->uuid,
            'language' => $conversation->language,
            'messages' => $this->conversations->getVisibleMessages($conversation, 30),
        ]);
    }

    public function showConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user('web');
        $sessionId = $this->actorSessionKey($request);

        $conversation = $this->conversations->findOwned($uuid, $user, $sessionId);
        if (! $conversation || $conversation->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Conversation not found.'], 404);
        }

        return response()->json([
            'ok' => true,
            'conversation_uuid' => $conversation->uuid,
            'language' => $conversation->language,
            'messages' => $this->conversations->getVisibleMessages($conversation, 30),
        ]);
    }

    public function message(Request $request): JsonResponse
    {
        if (! config('voice_assistant.enabled', true)) {
            return response()->json(['ok' => false, 'error_code' => 'disabled', 'message' => 'Voice assistant is currently disabled.'], 503);
        }

        $maxChars = max(100, (int) config('voice_assistant.context.max_message_chars', 800));

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:' . $maxChars],
            'conversation_uuid' => ['nullable', 'uuid'],
            'language' => ['nullable', 'string', 'max:16'],
            'page_context' => ['nullable', 'array'],
            'page_context.path' => ['nullable', 'string', 'max:255'],
            'page_context.city' => ['nullable', 'string', 'max:80'],
        ]);

        $text = trim($validated['message']);
        if ($text === '') {
            return response()->json(['ok' => false, 'message' => 'Please enter or speak a message.'], 422);
        }

        $result = $this->orchestrator->handleTextTurn(
            $text,
            $validated['conversation_uuid'] ?? null,
            (string) ($validated['language'] ?? 'auto'),
            $request->user('web'),
            $this->actorSessionKey($request),
            $validated['page_context'] ?? []
        );

        $response = response()->json($result['body'], $result['http_status']);
        if (! empty($result['body']['retry_after'])) {
            $response->header('Retry-After', (string) $result['body']['retry_after']);
        }

        return $response;
    }

    /**
     * Real-time Server-Sent Events (SSE) turn endpoint.
     * Streams completed sentences immediately so voice playback starts on sentence #1.
     */
    public function stream(Request $request): Response
    {
        if (! config('voice_assistant.enabled', true)) {
            return response()->json(['ok' => false, 'error_code' => 'disabled', 'message' => 'Voice assistant is currently disabled.'], 503);
        }

        $maxChars = max(100, (int) config('voice_assistant.context.max_message_chars', 800));
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:' . $maxChars],
            'conversation_uuid' => ['nullable', 'uuid'],
            'language' => ['nullable', 'string', 'max:16'],
            'page_context' => ['nullable', 'array'],
            'page_context.path' => ['nullable', 'string', 'max:255'],
            'page_context.city' => ['nullable', 'string', 'max:80'],
        ]);

        $text = trim($validated['message']);
        $user = $request->user('web');
        $sessionId = $this->actorSessionKey($request);
        $convUuid = $validated['conversation_uuid'] ?? null;
        $lang = (string) ($validated['language'] ?? 'auto');
        $pageCtx = $validated['page_context'] ?? [];

        // Release PHP session file lock before streaming so parallel requests don't stall on Windows XAMPP
        if ($request->hasSession()) {
            $request->session()->save();
        }

        return response()->stream(function () use ($text, $convUuid, $lang, $user, $sessionId, $pageCtx): void {
            if (function_exists('ini_set')) {
                @ini_set('zlib.output_compression', '0');
            }
            if (function_exists('ob_implicit_flush')) {
                @ob_implicit_flush(true);
            }
            // Flush initial padding comment so reverse proxies/Apache deliver SSE chunks immediately
            echo ':' . str_repeat(' ', 2048) . "\n\n";
            if (ob_get_level() > 0) {
                @ob_flush();
            }
            @flush();

            $emit = function (string $event, array $data): void {
                echo "event: {$event}\n";
                echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                @flush();
            };

            $this->orchestrator->handleStreamingTurn($text, $convUuid, $lang, $user, $sessionId, $pageCtx, $emit);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Content-Encoding' => 'none',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    public function transcribeAudio(Request $request): JsonResponse
    {
        if (! config('voice_assistant.enabled', true) || ! config('voice_assistant.audio_fallback.enabled', true)) {
            return response()->json(['ok' => false, 'message' => 'Audio transcription fallback is disabled.'], 503);
        }

        $maxKb = max(128, (int) config('voice_assistant.audio_fallback.max_upload_kb', 5120));

        $validated = $request->validate([
            'audio' => ['required', 'file', 'max:' . $maxKb],
            'language' => ['nullable', 'string', 'max:16'],
        ]);

        $file = $validated['audio'];
        $rawMime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $baseMime = trim(explode(';', $rawMime)[0]);
        if ($baseMime === 'application/octet-stream') {
            $clientMime = strtolower(trim(explode(';', (string) $file->getClientMimeType())[0]));
            $baseMime = $clientMime !== '' ? $clientMime : $baseMime;
        }
        $allowed = config('voice_assistant.audio_fallback.allowed_mimes', []);

        if (! in_array($baseMime, $allowed, true)) {
            return response()->json(['ok' => false, 'message' => 'Unsupported audio format.'], 422);
        }

        // WebM container recorded by MediaRecorder is audio-only; normalize for Gemini inlineData
        if ($baseMime === 'video/webm') {
            $baseMime = 'audio/webm';
        }

        // Read directly into memory and never store the recording permanently on disk
        $binary = file_get_contents($file->getRealPath());
        if ($binary === false || $binary === '') {
            return response()->json(['ok' => false, 'message' => 'Empty audio recording received.'], 422);
        }

        $result = $this->orchestrator->transcribeAudioClip(
            $binary,
            $baseMime,
            (string) ($validated['language'] ?? 'auto'),
            $request->user('web'),
            $this->actorSessionKey($request)
        );

        return response()->json($result['body'], $result['http_status']);
    }

    /**
     * Synthesize spoken WAV audio via Gemini TTS for natural English, Hindi & Telugu playback.
     * Never exposes API keys and never stores generated audio or transcripts on disk.
     */
    public function synthesizeSpeech(Request $request, GeminiTtsService $tts): Response
    {
        if (! config('voice_assistant.enabled', true) || ! config('voice_assistant.tts.enabled', true)) {
            return response()->json(['ok' => false, 'error_code' => 'tts_disabled', 'message' => 'Server speech synthesis is disabled.'], 503);
        }

        $maxChars = max(50, (int) config('voice_assistant.tts.max_chars', 600));
        $validated = $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:' . $maxChars],
            'language' => ['nullable', 'string', 'max:16'],
        ]);

        $user = $request->user('web');
        $sessionId = $this->actorSessionKey($request);
        $telemetry = app(\App\Services\VoiceAssistant\AssistantTelemetryService::class);

        $quota = $telemetry->checkQuota($user, $sessionId);
        if (! $quota['allowed']) {
            $telemetry->record(null, $user, $sessionId, 'gemini', $tts->model(), 'tts', 'quota_blocked', 0, 0, 0, 0, strtoupper((string) $quota['reason']), 'Daily quota exceeded.');

            return response()->json(['ok' => false, 'error_code' => 'quota_blocked', 'message' => 'Speech synthesis quota reached.'], 429);
        }

        $lang = $this->languages->resolveEffectiveLanguage(
            (string) ($validated['language'] ?? 'auto'),
            (string) $validated['text']
        );

        $result = $tts->synthesize((string) $validated['text'], $lang);

        $telemetry->record(
            null,
            $user,
            $sessionId,
            'gemini',
            $tts->model(),
            'tts',
            $result['ok'] ? 'ok' : ($result['error_status'] ?? 'error'),
            $result['input_tokens'],
            $result['output_tokens'],
            $result['latency_ms'],
            0,
            $result['error_code'],
            $result['error_message']
        );

        if (! $result['ok'] || $result['wav'] === null) {
            $status = match ($result['error_status']) {
                'rate_limited' => 429,
                'not_configured' => 503,
                'timeout' => 504,
                default => 502,
            };

            $resp = response()->json([
                'ok' => false,
                'error_code' => $result['error_status'] ?? 'tts_error',
                'message' => 'Unable to generate speech audio right now.',
            ], $status);

            if (! empty($result['retry_after'])) {
                $resp->header('Retry-After', (string) $result['retry_after']);
            }

            return $resp;
        }

        return response($result['wav'], 200, [
            'Content-Type' => 'audio/wav',
            'Content-Length' => (string) strlen($result['wav']),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
            'X-Maarto-TTS-Latency-Ms' => (string) $result['latency_ms'],
            'X-Maarto-TTS-Lang' => $lang,
        ]);
    }

    public function confirmAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action_token' => ['required', 'uuid'],
            'decision' => ['required', 'in:approve,cancel'],
        ]);

        $result = $this->pendingExecutor->handle(
            (string) $validated['action_token'],
            (string) $validated['decision'],
            $request->user('web'),
            $this->actorSessionKey($request),
            $request
        );

        return response()->json($result['body'], $result['http_status']);
    }

    public function clearConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user('web');
        $sessionId = $this->actorSessionKey($request);

        $conversation = $this->conversations->findOwned($uuid, $user, $sessionId);
        if (! $conversation) {
            return response()->json(['ok' => false, 'message' => 'Conversation not found.'], 404);
        }

        $this->conversations->clear($conversation);

        return response()->json(['ok' => true, 'message' => 'Conversation cleared.']);
    }

    /**
     * Privacy-safe client telemetry for STT failures, TTS fallback, and WebGL fallback.
     * Never accepts or stores private conversation transcripts.
     */
    public function recordClientEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event' => ['required', 'in:stt_failed,tts_fallback,webgl_fallback,live_reconnect'],
            'error_code' => ['nullable', 'string', 'max:50'],
        ]);

        $code = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', (string) ($validated['error_code'] ?? $validated['event'])));

        app(\App\Services\VoiceAssistant\AssistantTelemetryService::class)->record(
            null,
            $request->user('web'),
            $this->actorSessionKey($request),
            'browser',
            null,
            'client_event',
            in_array($validated['event'], ['stt_failed'], true) ? 'error' : 'ok',
            0,
            0,
            0,
            0,
            $validated['event'] === 'stt_failed' ? 'STT_FAILED' : $code,
            $validated['event'] === 'stt_failed' ? ('Browser STT error: ' . $code) : null
        );

        return response()->json(['ok' => true]);
    }

    private function actorSessionKey(Request $request): string
    {
        $key = $request->session()->get('maarto_va_guest_key');
        if (! is_string($key) || $key === '') {
            $key = $request->session()->getId();
            $request->session()->put('maarto_va_guest_key', $key);
        }

        return $key;
    }
}
