@php
    $vaCity = auth('web')->user()?->default_city ?: (request('city') ?: 'Hyderabad');
    $vaName = config('voice_assistant.assistant_name', 'Maarto Assistant');
    $vaVrmUrl = config('voice_assistant.avatar.vrm_url');
    if (! $vaVrmUrl && file_exists(public_path('assets/models/maarto-assistant.vrm'))) {
        $vaVrmUrl = asset('assets/models/maarto-assistant.vrm');
    }
@endphp
<div id="maartoVoiceRoot"
     class="mv-voice-only-root"
     data-message-url="{{ route('voice-assistant.message') }}"
     data-stream-url="{{ route('voice-assistant.stream') }}"
     data-audio-url="{{ route('voice-assistant.audio') }}"
     data-tts-url="{{ route('voice-assistant.tts') }}"
     data-tts-engine="{{ config('voice_assistant.tts.engine', 'hybrid') }}"
     data-silence-ms="{{ (int) config('voice_assistant.stt.silence_timeout_ms', 1200) }}"
     data-live-silence-ms="{{ (int) config('voice_assistant.live.silence_duration_ms', 650) }}"
     data-initial-no-speech-ms="{{ (int) config('voice_assistant.stt.initial_no_speech_ms', 10000) }}"
     data-debug-mode="{{ config('voice_assistant.debug_mode', false) ? '1' : '0' }}"
     data-confirm-url="{{ route('voice-assistant.confirm') }}"
     data-client-event-url="{{ route('voice-assistant.client-event') }}"
     data-live-session-url="{{ route('voice-assistant.live.session.create') }}"
     data-live-tool-url="{{ route('voice-assistant.live.tool.execute') }}"
     data-live-state-url="{{ route('voice-assistant.live.state.update') }}"
     data-live-end-url-template="{{ url('/voice-assistant/live/session/__UUID__') }}"
     data-live-enabled="{{ config('voice_assistant.live.enabled', true) ? '1' : '0' }}"
     data-3d-enabled="{{ config('voice_assistant.avatar.enabled_3d', true) ? '1' : '0' }}"
     data-vrm-url="{{ $vaVrmUrl ?? '' }}"
     data-three-cdn="{{ config('voice_assistant.avatar.cdn_base', 'https://cdn.jsdelivr.net/npm') }}"
     data-three-version="{{ config('voice_assistant.avatar.three_version', '0.186.0') }}"
     data-three-vrm-version="{{ config('voice_assistant.avatar.three_vrm_version', '3.6.1') }}"
     data-city="{{ $vaCity }}"
     data-page-path="/{{ ltrim(request()->path(), '/') }}"
     data-default-lang="{{ config('voice_assistant.default_language', 'auto') }}"
     data-configured="{{ trim((string) config('voice_assistant.gemini.api_key', '')) !== '' ? '1' : '0' }}"
     data-authenticated="{{ auth('web')->check() ? '1' : '0' }}"
     data-verified="{{ auth('web')->check() && (auth('web')->user()->hasVerifiedEmail() || auth('web')->user()->hasVerifiedPhone()) ? '1' : '0' }}"
     data-audio-fallback="{{ config('voice_assistant.audio_fallback.enabled', true) ? '1' : '0' }}"
     data-max-chars="{{ (int) config('voice_assistant.context.max_message_chars', 800) }}">

    <button type="button"
            id="mvCharacterBtn"
            class="mv-character-trigger"
            data-state="idle"
            aria-label="{{ $vaName }} — Tap to speak"
            aria-pressed="false">
        <span class="mv-character-aura" aria-hidden="true"></span>
        <span id="mvCanvasWrap" class="mv-canvas-wrap" aria-hidden="true"></span>
    </button>
</div>
