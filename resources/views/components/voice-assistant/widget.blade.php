@php
    $vaCity = auth('web')->user()?->default_city ?: (request('city') ?: 'Hyderabad');
    $vaName = config('voice_assistant.assistant_name', 'Maarto Assistant');

    $resolveMascotUrl = static function (string $configKey, string $fallback): string {
        $rel = ltrim((string) config("voice_assistant.avatar.{$configKey}", $fallback), '/');
        if (str_starts_with($rel, 'http://') || str_starts_with($rel, 'https://')) {
            return $rel;
        }
        $abs = public_path($rel);
        $ver = file_exists($abs) ? filemtime($abs) : null;
        return asset($rel) . ($ver ? '?v=' . $ver : '');
    };

    $mascotIdleUrl = $resolveMascotUrl('mascot_idle', 'assets/images/mascot/maarto-mascot-idle.webp');
    $mascotWelcomeUrl = $resolveMascotUrl('mascot_welcome', 'assets/images/mascot/maarto-mascot-welcome.webp');
    $mascotAvatarUrl = $resolveMascotUrl('mascot_avatar', 'assets/images/mascot/maarto-mascot-avatar.webp');
@endphp
<div id="maartoVoiceRoot"
     class="mv-voice-only-root"
     data-ui-mode="voice-only"
     data-message-url="{{ route('voice-assistant.message') }}"
     data-stream-url="{{ route('voice-assistant.stream') }}"
     data-audio-url="{{ route('voice-assistant.audio') }}"
     data-tts-url="{{ route('voice-assistant.tts') }}"
     data-tts-engine="{{ config('voice_assistant.tts.engine', 'hybrid') }}"
     data-silence-ms="{{ (int) config('voice_assistant.stt.silence_timeout_ms', 1200) }}"
     data-live-silence-ms="{{ (int) config('voice-assistant.live.silence_duration_ms', 650) }}"
     data-initial-no-speech-ms="{{ (int) config('voice_assistant.stt.initial_no_speech_ms', 10000) }}"
     data-debug-mode="{{ config('voice_assistant.debug_mode', false) ? '1' : '0' }}"
     data-confirm-url="{{ route('voice-assistant.confirm') }}"
     data-client-event-url="{{ route('voice-assistant.client-event') }}"
     data-live-session-url="{{ route('voice-assistant.live.session.create') }}"
     data-live-tool-url="{{ route('voice-assistant.live.tool.execute') }}"
     data-live-state-url="{{ route('voice-assistant.live.state.update') }}"
     data-live-end-url-template="{{ url('/voice-assistant/live/session/__UUID__') }}"
     data-live-enabled="{{ config('voice_assistant.live.enabled', true) ? '1' : '0' }}"
     data-city="{{ $vaCity }}"
     data-page-path="/{{ ltrim(request()->path(), '/') }}"
     data-default-lang="{{ config('voice_assistant.default_language', 'auto') }}"
     data-configured="{{ trim((string) config('voice_assistant.gemini.api_key', '')) !== '' ? '1' : '0' }}"
     data-authenticated="{{ auth('web')->check() ? '1' : '0' }}"
     data-verified="{{ auth('web')->check() && (auth('web')->user()->hasVerifiedEmail() || auth('web')->user()->hasVerifiedPhone()) ? '1' : '0' }}"
     data-audio-fallback="{{ config('voice_assistant.audio_fallback.enabled', true) ? '1' : '0' }}"
     data-max-chars="{{ (int) config('voice_assistant.context.max_message_chars', 800) }}">

    {{-- Expanded Voice-Only 3D Character Stage (NO text inputs, NO chat window) --}}
    <div id="mvVoiceStage"
         class="mv-voice-stage"
         data-state="idle"
         role="region"
         aria-label="{{ $vaName }} — Voice Only">

        {{-- Minimal Top Bar: Minimize Control Only --}}
        <div class="mv-top-bar">
            <button type="button"
                    id="mvMinimizeBtn"
                    class="mv-minimize-btn"
                    aria-label="Minimize voice assistant"
                    title="Minimize">
                <i class="fa-solid fa-minus" aria-hidden="true"></i>
            </button>
        </div>

        {{-- Central Prominent 3D Maarto Mascot (Clickable to Speak / Interrupt) --}}
        <button type="button"
                id="mvCharacterBtn"
                class="mv-character-stage-btn"
                data-state="idle"
                aria-label="Tap to speak with {{ $vaName }}"
                aria-pressed="false">
            <span class="mv-stage-aura" aria-hidden="true"></span>
            <span class="mv-stage-ring" aria-hidden="true"></span>
            <span class="mv-mascot-figure" id="mvMascotFigure">
                <span class="mv-antenna-glow" aria-hidden="true"></span>
                <img class="mv-mascot-img mv-mascot-img--idle"
                     src="{{ $mascotIdleUrl }}"
                     alt="Maarto 3D Voice Assistant"
                     width="190"
                     height="282"
                     decoding="async">
                <img class="mv-mascot-img mv-mascot-img--welcome"
                     src="{{ $mascotWelcomeUrl }}"
                     alt="Maarto 3D Voice Assistant greeting"
                     width="195"
                     height="282"
                     decoding="async">
            </span>
        </button>

        {{-- Minimal Waveform Visualization --}}
        <div class="mv-waveform" id="mvWaveform" aria-hidden="true">
            <span></span><span></span><span></span><span></span><span></span><span></span><span></span>
        </div>

        {{-- Short Status Label Only (NO Pause, NO Stop, NO extra voice buttons) --}}
        <div class="mv-status-pill" id="mvStatusPill" data-state="idle" role="status" aria-live="polite">
            <span class="mv-status-dot" aria-hidden="true"></span>
            <span id="mvStatusText">Tap to Speak</span>
        </div>
    </div>

    {{-- Minimized Floating 3D Character Trigger --}}
    <button type="button"
            id="mvLauncherBtn"
            class="mv-launcher-btn"
            data-state="idle"
            aria-label="Open Maarto 3D Voice Assistant"
            aria-expanded="true"
            hidden>
        <span class="mv-launcher-glow" aria-hidden="true"></span>
        <img src="{{ $mascotAvatarUrl }}"
             alt="Maarto Voice Assistant"
             width="64"
             height="64"
             loading="lazy"
             decoding="async">
        <span class="mv-launcher-tooltip" role="tooltip">Tap to Speak</span>
    </button>
</div>
