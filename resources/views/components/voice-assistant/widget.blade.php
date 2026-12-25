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
    $mascotListeningUrl = $resolveMascotUrl('mascot_listening', 'assets/images/mascot/maarto-mascot-listening.webp');
    $mascotThinkingUrl = $resolveMascotUrl('mascot_thinking', 'assets/images/mascot/maarto-mascot-thinking.webp');
    $mascotProcessingUrl = $resolveMascotUrl('mascot_processing', 'assets/images/mascot/maarto-mascot-processing.webp');
    $mascotSpeakingUrl = $resolveMascotUrl('mascot_speaking', 'assets/images/mascot/maarto-mascot-speaking.webp');
    $mascotSuccessUrl = $resolveMascotUrl('mascot_success', 'assets/images/mascot/maarto-mascot-success.webp');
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
     data-city="{{ $vaCity }}"
     data-page-path="/{{ ltrim(request()->path(), '/') }}"
     data-default-lang="{{ config('voice_assistant.default_language', 'auto') }}"
     data-configured="{{ trim((string) config('voice_assistant.gemini.api_key', '')) !== '' ? '1' : '0' }}"
     data-authenticated="{{ auth('web')->check() ? '1' : '0' }}"
     data-verified="{{ auth('web')->check() && (auth('web')->user()->hasVerifiedEmail() || auth('web')->user()->hasVerifiedPhone()) ? '1' : '0' }}"
     data-audio-fallback="{{ config('voice_assistant.audio_fallback.enabled', true) ? '1' : '0' }}"
     data-max-chars="{{ (int) config('voice_assistant.context.max_message_chars', 800) }}">

    {{-- Expanded Voice-Only 3D Character Stage (NO text inputs, NO chat window, NO transcripts) --}}
    <div id="mvVoiceStage"
         class="mv-voice-stage"
         data-state="idle"
         data-pose="idle"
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

            {{-- Subtle Energy / Thought / Success Floating Particles --}}
            <span class="mv-particles" id="mvParticles" aria-hidden="true">
                <span></span><span></span><span></span><span></span><span></span><span></span>
            </span>

            {{-- Mascot Animated Figure Rig (GSAP Body/Head/Tilt/Breathing Target) --}}
            <span class="mv-mascot-figure" id="mvMascotFigure">
                <span class="mv-antenna-glow" aria-hidden="true"></span>

                {{-- Pixel-Locked 377x560 Layer Container: Crossfading Exact Mascot Poses + Live SVG Facial Rig --}}
                <span class="mv-mascot-canvas" id="mvMascotCanvas">
                    <img class="mv-mascot-img mv-mascot-img--pose is-active"
                         data-pose="idle"
                         src="{{ $mascotIdleUrl }}"
                         alt="Maarto 3D Voice Assistant"
                         width="377"
                         height="560"
                         decoding="async">
                    <img class="mv-mascot-img mv-mascot-img--pose"
                         data-pose="listening"
                         src="{{ $mascotListeningUrl }}"
                         alt=""
                         aria-hidden="true"
                         width="377"
                         height="560"
                         decoding="async">
                    <img class="mv-mascot-img mv-mascot-img--pose"
                         data-pose="thinking"
                         src="{{ $mascotThinkingUrl }}"
                         alt=""
                         aria-hidden="true"
                         width="377"
                         height="560"
                         decoding="async">
                    <img class="mv-mascot-img mv-mascot-img--pose"
                         data-pose="processing"
                         src="{{ $mascotProcessingUrl }}"
                         alt=""
                         aria-hidden="true"
                         width="377"
                         height="560"
                         decoding="async">
                    <img class="mv-mascot-img mv-mascot-img--pose"
                         data-pose="speaking"
                         src="{{ $mascotSpeakingUrl }}"
                         alt=""
                         aria-hidden="true"
                         width="377"
                         height="560"
                         decoding="async">
                    <img class="mv-mascot-img mv-mascot-img--pose"
                         data-pose="success"
                         src="{{ $mascotSuccessUrl }}"
                         alt=""
                         aria-hidden="true"
                         width="377"
                         height="560"
                         decoding="async">

                    {{-- Pixel-Locked Transparent SVG Facial & Antenna Overlay (377x560) --}}
                    <svg class="mv-face-svg"
                         id="mvFaceSvg"
                         viewBox="0 0 377 560"
                         fill="none"
                         xmlns="http://www.w3.org/2000/svg"
                         aria-hidden="true">
                        <defs>
                            <radialGradient id="mvAntGlowOrange" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#FFB366" stop-opacity="0.92"/>
                                <stop offset="48%" stop-color="#FB7F2D" stop-opacity="0.48"/>
                                <stop offset="100%" stop-color="#FB7F2D" stop-opacity="0"/>
                            </radialGradient>
                            <radialGradient id="mvAntGlowGreen" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#7AF085" stop-opacity="0.88"/>
                                <stop offset="50%" stop-color="#109E1C" stop-opacity="0.45"/>
                                <stop offset="100%" stop-color="#109E1C" stop-opacity="0"/>
                            </radialGradient>
                            <radialGradient id="mvBlushGrad" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#FF8A65" stop-opacity="0.44"/>
                                <stop offset="100%" stop-color="#FF8A65" stop-opacity="0"/>
                            </radialGradient>
                            <radialGradient id="mvFacePatchGrad" cx="50%" cy="35%" r="65%">
                                <stop offset="0%" stop-color="#FBFBFB"/>
                                <stop offset="68%" stop-color="#F2F2F2"/>
                                <stop offset="100%" stop-color="#E7E7E7" stop-opacity="0.95"/>
                            </radialGradient>
                            <linearGradient id="mvLidGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#0C0908"/>
                                <stop offset="78%" stop-color="#1A120E"/>
                                <stop offset="100%" stop-color="#2E1C10"/>
                            </linearGradient>
                            <clipPath id="mvClipLensL">
                                <ellipse id="mvClipEllipseL" cx="129" cy="165" rx="28" ry="28"/>
                            </clipPath>
                            <clipPath id="mvClipLensR">
                                <ellipse id="mvClipEllipseR" cx="209" cy="162" rx="28.5" ry="28.5"/>
                            </clipPath>
                        </defs>

                        {{-- Dynamic Antenna Tip Illumination Nodes --}}
                        <g id="mvAntennaSparks" class="mv-ant-sparks">
                            <circle id="mvAntSparkL" cx="88" cy="52" r="24" fill="url(#mvAntGlowOrange)"/>
                            <circle id="mvAntSparkM" cx="169" cy="20" r="26" fill="url(#mvAntGlowOrange)"/>
                            <circle id="mvAntSparkR" cx="247" cy="52" r="24" fill="url(#mvAntGlowOrange)"/>
                        </g>

                        {{-- Subtle Cheek Blush --}}
                        <g id="mvCheekBlush" class="mv-cheek-blush">
                            <ellipse id="mvBlushL" cx="104" cy="204" rx="18" ry="11" fill="url(#mvBlushGrad)"/>
                            <ellipse id="mvBlushR" cx="236" cy="198" rx="18" ry="11" fill="url(#mvBlushGrad)"/>
                        </g>

                        {{-- Subtle Expressive Brow Arcs (hidden during pure idle to preserve exact original look) --}}
                        <g id="mvBrows" class="mv-brows">
                            <path id="mvBrowL" d="M108 122 Q129 113 149 122" stroke="#FB7F2D" stroke-width="4.5" stroke-linecap="round"/>
                            <path id="mvBrowR" d="M189 119 Q210 110 230 119" stroke="#FB7F2D" stroke-width="4.5" stroke-linecap="round"/>
                        </g>

                        {{-- Eye Glint / Direction Tracking + Natural Eyelid Blink Shutters --}}
                        <g id="mvEyeRig">
                            <g clip-path="url(#mvClipLensL)">
                                <g id="mvGlintL">
                                    <ellipse cx="120" cy="154" rx="7.2" ry="4.6" transform="rotate(-24 120 154)" fill="#FFFFFF" opacity="0.28"/>
                                    <circle cx="137" cy="175" r="2.6" fill="#FFFFFF" opacity="0.16"/>
                                </g>
                                <rect id="mvLidL" x="96" y="132" width="66" height="0" rx="6" fill="url(#mvLidGrad)"/>
                                <path id="mvHappyArcL" d="M111 169 Q129 152 147 169" stroke="#FFB366" stroke-width="4" stroke-linecap="round" opacity="0"/>
                            </g>
                            <g clip-path="url(#mvClipLensR)">
                                <g id="mvGlintR">
                                    <ellipse cx="200" cy="151" rx="7.2" ry="4.6" transform="rotate(-24 200 151)" fill="#FFFFFF" opacity="0.28"/>
                                    <circle cx="217" cy="172" r="2.6" fill="#FFFFFF" opacity="0.16"/>
                                </g>
                                <rect id="mvLidR" x="176" y="129" width="66" height="0" rx="6" fill="url(#mvLidGrad)"/>
                                <path id="mvHappyArcR" d="M191 166 Q209 149 227 166" stroke="#FFB366" stroke-width="4" stroke-linecap="round" opacity="0"/>
                            </g>
                        </g>

                        {{-- Real-Time Audio Lip-Sync Mouth Overlay (ONLY visible during active audio playback / mouth morphs) --}}
                        <g id="mvMouthRig" class="mv-mouth-rig" opacity="0">
                            {{-- Seamless white chin patch matching exact shaded face behind mouth cavity --}}
                            <ellipse id="mvMouthPatch" cx="185" cy="214" rx="39" ry="20" fill="url(#mvFacePatchGrad)"/>

                            {{-- Shape 1: Closed relaxed smile --}}
                            <path id="mvMouthClosed"
                                  d="M161 208 Q185 219 209 206"
                                  stroke="#2A1D1B" stroke-width="3.6" stroke-linecap="round" fill="none" opacity="1"/>

                            {{-- Shape 2: Slightly open speaking mouth --}}
                            <g id="mvMouthHalf" opacity="0">
                                <path d="M159 205 Q185 209 211 203 Q205 221 185 222 Q165 221 159 205 Z" fill="#230E0D"/>
                                <path d="M169 216 Q185 210 201 215 Q195 221 185 222 Q175 221 169 216 Z" fill="#E0433E"/>
                            </g>

                            {{-- Shape 3: Wide open energetic speaking mouth --}}
                            <g id="mvMouthOpen" opacity="0">
                                <path d="M153 203 Q185 208 217 201 Q212 229 185 231 Q158 229 153 203 Z" fill="#1F0B0A"/>
                                <path d="M164 205 Q185 209 206 204 L204 209 Q185 213 166 209 Z" fill="#FFFFFF" opacity="0.92"/>
                                <path d="M166 221 Q185 213 204 220 Q197 230 185 231 Q173 230 166 221 Z" fill="#E64A42"/>
                            </g>

                            {{-- Shape 4: Rounded "O" vowel mouth --}}
                            <g id="mvMouthRoundO" opacity="0">
                                <ellipse cx="185" cy="214" rx="14" ry="13.5" fill="#1F0B0A"/>
                                <ellipse cx="185" cy="221" rx="8.5" ry="5" fill="#E0433E"/>
                            </g>

                            {{-- Shape 5: Warm wide smile --}}
                            <g id="mvMouthSmile" opacity="0">
                                <path d="M154 203 Q185 211 216 201 Q209 224 185 226 Q161 224 154 203 Z" fill="#220D0C"/>
                                <path d="M167 219 Q185 212 203 218 Q195 225 185 226 Q175 225 167 219 Z" fill="#E64A42"/>
                            </g>
                        </g>
                    </svg>
                </span>
            </span>
        </button>

        {{-- Minimal Waveform Visualization --}}
        <div class="mv-waveform" id="mvWaveform" aria-hidden="true">
            <span></span><span></span><span></span><span></span><span></span><span></span><span></span>
        </div>

        {{-- Minimal Status Pill Only (NO technical jargon, NO chat text, NO Pause/Stop buttons) --}}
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
