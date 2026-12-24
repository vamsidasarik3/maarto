<?php

namespace App\Services\VoiceAssistant;

class LanguageResolver
{
    public const SUPPORTED = ['auto', 'en-IN', 'hi-IN', 'te-IN'];

    public function normalize(?string $language): string
    {
        $lang = trim((string) $language);

        return in_array($lang, self::SUPPORTED, true) ? $lang : 'auto';
    }

    /**
     * Resolve effective response language from requested preference + actual message script.
     *
     * Note: We honestly rely on explicit selection or Unicode script detection
     * (Devanagari -> hi-IN, Telugu -> te-IN, Latin -> en-IN).
     */
    public function resolveEffectiveLanguage(string $requestedLanguage, string $text = '', ?string $fallback = 'en-IN'): string
    {
        $requested = $this->normalize($requestedLanguage);
        if ($requested !== 'auto') {
            return $requested;
        }

        $detected = $this->detectScriptLanguage($text);
        if ($detected !== null) {
            return $detected;
        }

        $normalizedFallback = $this->normalize($fallback);

        return $normalizedFallback === 'auto' ? 'en-IN' : $normalizedFallback;
    }

    public function detectScriptLanguage(string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        // Telugu Unicode block: U+0C00–U+0C7F
        if (preg_match('/[\x{0C00}-\x{0C7F}]/u', $text)) {
            return 'te-IN';
        }

        // Devanagari Unicode block: U+0900–U+097F
        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            return 'hi-IN';
        }

        // Latin characters present
        if (preg_match('/[A-Za-z]/', $text)) {
            return 'en-IN';
        }

        return null;
    }

    public function languageInstructionName(string $effectiveLang): string
    {
        return match ($effectiveLang) {
            'hi-IN' => 'Hindi (written in natural Devanagari script, simple everyday phrasing)',
            'te-IN' => 'Telugu (written in natural Telugu script, simple everyday phrasing)',
            default => 'English (Indian English, clear and natural phrasing)',
        };
    }

    public function localizedMessage(string $key, string $effectiveLang): string
    {
        $messages = [
            'not_configured' => [
                'en-IN' => 'The AI assistant is not configured yet. Please set GEMINI_API_KEY in the server environment.',
                'hi-IN' => 'एआई सहायक अभी कॉन्फ़िगर नहीं है। कृपया सर्वर पर GEMINI_API_KEY सेट करें।',
                'te-IN' => 'AI అసిస్టెంట్ ఇంకా కాన్ఫిగర్ చేయబడలేదు. దయచేసి సర్వర్‌లో GEMINI_API_KEY సెట్ చేయండి.',
            ],
            'rate_limited' => [
                'en-IN' => 'The assistant is temporarily unavailable. Please try again later.',
                'hi-IN' => 'सहायक अस्थायी रूप से अनुपलब्ध है। कृपया थोड़ी देर बाद फिर प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ తాత్కాలికంగా అందుబాటులో లేదు. దయచేసి కొద్దిసేపటి తర్వాత మళ్లీ ప్రయత్నించండి.',
            ],
            'quota_blocked' => [
                'en-IN' => 'The assistant is temporarily unavailable. Please try again later.',
                'hi-IN' => 'सहायक की आज की उपयोग सीमा पूरी हो गई है। कृपया बाद में फिर प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ నేటి వినియోగ పరిమితికి చేరుకుంది. దయచేసి తర్వాత మళ్లీ ప్రయత్నించండి.',
            ],
            'timeout' => [
                'en-IN' => 'The assistant is taking longer than expected. Please try again.',
                'hi-IN' => 'सहायक को जवाब देने में अपेक्षा से अधिक समय लग रहा है। कृपया फिर से प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ సమాధానం ఇవ్వడానికి ఎక్కువ సమయం తీసుకుంటోంది. దయచేసి మళ్లీ ప్రయత్నించండి.',
            ],
            'provider_error' => [
                'en-IN' => 'Unable to connect to the assistant right now. Please try again.',
                'hi-IN' => 'अभी सहायक से संपर्क नहीं हो सका। कृपया फिर से प्रयास करें।',
                'te-IN' => 'ప్రస్తుతం అసిస్టెంట్‌ను చేరుకోలేకపోయాము. దయచేసి మళ్లీ ప్రయత్నించండి.',
            ],
            'empty_fallback' => [
                'en-IN' => 'I am not sure how to help with that. Could you rephrase your question?',
                'hi-IN' => 'मैं इस बारे में पूरी तरह निश्चित नहीं हूँ। क्या आप अपना सवाल दूसरे शब्दों में पूछ सकते हैं?',
                'te-IN' => 'దీని గురించి నాకు పూర్తిగా ఖచ్చితంగా తెలియదు. దయచేసి మీ ప్రశ్నను మరో విధంగా అడగగలరా?',
            ],
        ];

        return $messages[$key][$effectiveLang] ?? $messages[$key]['en-IN'] ?? 'Something went wrong.';
    }
}
