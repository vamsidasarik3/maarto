<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feature Toggle & Mode
    |--------------------------------------------------------------------------
    | Modes:
    |  - pipeline: Browser STT -> Laravel -> Gemini Text/Tools -> Browser TTS
    |  - live: Reserved for Phase 2 Gemini Live API ephemeral token streaming
    */
    'enabled' => (bool) env('VOICE_ASSISTANT_ENABLED', true),
    'debug_mode' => (bool) env('AI_ASSISTANT_DEBUG', false),
    'mode' => env('VOICE_ASSISTANT_MODE', 'pipeline'),
    'provider' => env('VOICE_ASSISTANT_PROVIDER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Assistant Persona & Localization
    |--------------------------------------------------------------------------
    */
    'assistant_name' => env('VOICE_ASSISTANT_NAME', 'Maarto Assistant'),
    'default_language' => env('VOICE_ASSISTANT_DEFAULT_LANG', 'auto'),
    'languages' => [
        'auto' => [
            'label' => 'Automatic Language Detection',
            'native_label' => 'Auto Detect',
            'bcp47' => 'en-IN',
            'note' => 'Automatically detects English, Hindi, Telugu, or Tamil (including mixed-language and Romanized input).',
        ],
        'en-IN' => [
            'label' => 'English',
            'native_label' => 'English',
            'bcp47' => 'en-IN',
            'name' => 'English (India)',
        ],
        'hi-IN' => [
            'label' => 'Hindi',
            'native_label' => 'हिंदी (Hindi)',
            'bcp47' => 'hi-IN',
            'name' => 'Hindi (India)',
        ],
        'te-IN' => [
            'label' => 'Telugu',
            'native_label' => 'తెలుగు (Telugu)',
            'bcp47' => 'te-IN',
            'name' => 'Telugu (India)',
        ],
        'ta-IN' => [
            'label' => 'Tamil',
            'native_label' => 'தமிழ் (Tamil)',
            'bcp47' => 'ta-IN',
            'name' => 'Tamil (India)',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Gemini Configuration (Server-Side Only — Never Expose to Frontend)
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'base_url' => rtrim((string) env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
        'text_model' => env('GEMINI_MODEL', env('GEMINI_TEXT_MODEL', 'gemini-3.8-flash')),
        'audio_model' => env('GEMINI_AUDIO_MODEL', env('GEMINI_MODEL', env('GEMINI_TEXT_MODEL', 'gemini-3.8-flash'))),
        'live_model' => env('GEMINI_LIVE_MODEL', 'gemini-3.8-live'),
        'timeout_seconds' => (int) env('GEMINI_TIMEOUT_SECONDS', 25),
        'connect_timeout_seconds' => (int) env('GEMINI_CONNECT_TIMEOUT_SECONDS', 15),
        'max_retries' => (int) env('GEMINI_MAX_RETRIES', 1),
        'temperature' => (float) env('GEMINI_TEMPERATURE', 0.4),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Real-Time Gemini Live API (WebSocket Constrained + Ephemeral Tokens)
    |--------------------------------------------------------------------------
    */
    'live' => [
        'enabled' => (bool) env('VOICE_ASSISTANT_LIVE_ENABLED', true),
        'ws_url' => env(
            'GEMINI_LIVE_WS_URL',
            'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained'
        ),
        'voice_name' => env('GEMINI_LIVE_VOICE_NAME', 'Kore'),
        'silence_duration_ms' => (int) env('GEMINI_LIVE_SILENCE_MS', 650),
        'require_auth' => (bool) env('VOICE_ASSISTANT_LIVE_REQUIRE_AUTH', false),
        'new_session_ttl_seconds' => (int) env('VOICE_ASSISTANT_LIVE_NEW_SESSION_TTL', 60),
        'session_ttl_seconds' => (int) env('VOICE_ASSISTANT_LIVE_SESSION_TTL', 1800), // 30 min
        'silence_warning_seconds' => (int) env('VOICE_ASSISTANT_SILENCE_WARNING_SECONDS', 45),
        'silence_disconnect_seconds' => (int) env('VOICE_ASSISTANT_SILENCE_DISCONNECT_SECONDS', 75),
        'max_reconnect_attempts' => (int) env('VOICE_ASSISTANT_MAX_RECONNECTS', 3),
        'auto_fallback_to_pipeline' => (bool) env('VOICE_ASSISTANT_AUTO_FALLBACK', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Context, Tool Loop & Audio Fallback Limits
    |--------------------------------------------------------------------------
    */
    'context' => [
        'max_history_messages' => (int) env('VOICE_ASSISTANT_MAX_HISTORY', 6),
        'max_message_chars' => (int) env('VOICE_ASSISTANT_MAX_MESSAGE_CHARS', 800),
        'max_tool_hops' => (int) env('VOICE_ASSISTANT_MAX_TOOL_HOPS', 3),
    ],

    'stt' => [
        'silence_timeout_ms' => (int) env('VOICE_ASSISTANT_SILENCE_MS', 1200),
        'initial_no_speech_ms' => (int) env('VOICE_ASSISTANT_INITIAL_NO_SPEECH_MS', 10000),
    ],

    'audio_fallback' => [
        'enabled' => (bool) env('VOICE_ASSISTANT_AUDIO_FALLBACK', true),
        'max_upload_kb' => (int) env('VOICE_ASSISTANT_AUDIO_MAX_KB', 5120), // 5 MB
        'allowed_mimes' => ['audio/webm', 'video/webm', 'audio/ogg', 'audio/wav', 'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/flac'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Speech Synthesis (TTS) — Dual-Layer Hybrid (Browser Instant + Gemini WAV)
    |--------------------------------------------------------------------------
    | Engines:
    |  - hybrid: Browser speechSynthesis for EN when available; Gemini neural TTS
    |            for HI/TE or whenever browser TTS lacks a voice or fails.
    |  - gemini: Always use Gemini neural TTS first, falling back to browser TTS.
    |  - browser: Use browser speechSynthesis only.
    */
    'tts' => [
        'enabled' => (bool) env('VOICE_ASSISTANT_TTS_ENABLED', true),
        'engine' => env('VOICE_ASSISTANT_TTS_ENGINE', 'hybrid'),
        'model' => env('GEMINI_TTS_MODEL', 'gemini-2.5-flash-preview-tts'),
        'voice_name' => env('GEMINI_TTS_VOICE_NAME', 'Kore'),
        'max_chars' => (int) env('VOICE_ASSISTANT_TTS_MAX_CHARS', 600),
        'timeout_seconds' => (int) env('GEMINI_TTS_TIMEOUT_SECONDS', 25),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quotas & Privacy Controls
    |--------------------------------------------------------------------------
    */
    'quotas' => [
        'global_daily_requests' => (int) env('VOICE_ASSISTANT_GLOBAL_DAILY_LIMIT', 1200),
        'per_actor_daily_requests' => (int) env('VOICE_ASSISTANT_ACTOR_DAILY_LIMIT', 80),
        'per_minute_throttle' => (int) env('VOICE_ASSISTANT_RPM_LIMIT', 15),
    ],

    'privacy' => [
        'redact_pii_for_llm' => (bool) env('VOICE_ASSISTANT_REDACT_PII', true),
        'log_channel' => env('VOICE_ASSISTANT_LOG_CHANNEL', 'single'),
    ],

    /*
    |--------------------------------------------------------------------------
    | 3D Animated AI Character (Three.js r186 + @pixiv/three-vrm v3.6.1)
    |--------------------------------------------------------------------------
    | Drop a VRoid Studio VRM 1.0 export at public/assets/models/maarto-assistant.vrm
    | or set VOICE_ASSISTANT_VRM_URL. When absent, a lightweight procedural 3D
    | Maarto companion renders automatically using Three.js.
    */
    'avatar' => [
        'enabled_3d' => (bool) env('VOICE_ASSISTANT_3D_ENABLED', true),
        'vrm_url' => env('VOICE_ASSISTANT_VRM_URL', null),
        'default_visible' => (bool) env('VOICE_ASSISTANT_3D_VISIBLE', true),
        'three_version' => '0.186.0',
        'three_vrm_version' => '3.6.1',
        'cdn_base' => rtrim((string) env('VOICE_ASSISTANT_3D_CDN', 'https://cdn.jsdelivr.net/npm'), '/'),
        // Decoupled 3D mascot image assets (swap independently without touching voice logic or UI model)
        'mascot_idle' => env('VOICE_ASSISTANT_MASCOT_IDLE', 'assets/images/mascot/maarto-mascot-idle.webp'),
        'mascot_welcome' => env('VOICE_ASSISTANT_MASCOT_WELCOME', 'assets/images/mascot/maarto-mascot-welcome.webp'),
        'mascot_listening' => env('VOICE_ASSISTANT_MASCOT_LISTENING', 'assets/images/mascot/maarto-mascot-listening.webp'),
        'mascot_thinking' => env('VOICE_ASSISTANT_MASCOT_THINKING', 'assets/images/mascot/maarto-mascot-thinking.webp'),
        'mascot_processing' => env('VOICE_ASSISTANT_MASCOT_PROCESSING', 'assets/images/mascot/maarto-mascot-processing.webp'),
        'mascot_speaking' => env('VOICE_ASSISTANT_MASCOT_SPEAKING', 'assets/images/mascot/maarto-mascot-speaking.webp'),
        'mascot_success' => env('VOICE_ASSISTANT_MASCOT_SUCCESS', 'assets/images/mascot/maarto-mascot-success.webp'),
        'mascot_avatar' => env('VOICE_ASSISTANT_MASCOT_AVATAR', 'assets/images/mascot/maarto-mascot-avatar.webp'),
    ],
];
