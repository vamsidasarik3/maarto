<?php

namespace App\Services\VoiceAssistant;

class LanguageResolver
{
    public const SUPPORTED = ['auto', 'en-IN', 'hi-IN', 'te-IN', 'ta-IN'];

    public function normalize(?string $language): string
    {
        $lang = trim((string) $language);

        return in_array($lang, self::SUPPORTED, true) ? $lang : 'auto';
    }

    /**
     * Resolve effective response language from requested preference + script or Romanized cue detection.
     *
     * Supports English (en-IN), Hindi (hi-IN), Telugu (te-IN), and Tamil (ta-IN),
     * including common Hinglish, Teluglish, and Tanglish Romanized expressions.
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

        // Tamil Unicode block: U+0B80–U+0BFF
        if (preg_match('/[\x{0B80}-\x{0BFF}]/u', $text)) {
            return 'ta-IN';
        }

        // Telugu Unicode block: U+0C00–U+0C7F
        if (preg_match('/[\x{0C00}-\x{0C7F}]/u', $text)) {
            return 'te-IN';
        }

        // Devanagari Unicode block: U+0900–U+097F
        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            return 'hi-IN';
        }

        // Common Romanized (Tanglish / Teluglish / Hinglish) intent & conversational cues
        if (preg_match('/\b(enaku|enakku|ennoda|sevai|sevaigal|kaattu|kaattunga|kattunga|kudu|kudunga|epdi|eppadi|evlo|evvalavu|venum|vendum|irukka|iruku|poga|pogalam|theriyum|vanakkam|nandri|illa|illai|paakanum|parunga|panren|pannunga|enakaga)\b/i', $text)) {
            return 'ta-IN';
        }
        if (preg_match('/\b(naaku|naku|naa|kaavali|kavali|chupinchu|chupandi|chupiyandi|cheppu|cheppandi|ekkada|ekkadundi|ela|entha|undi|unnayi|unna|cheskovali|vellu|veldam|namaskaram|dhanyavadalu|ledu|levu|kavalante)\b/i', $text)) {
            return 'te-IN';
        }
        if (preg_match('/\b(mujhe|mujhko|mera|meri|mere|dikhao|dikhaiye|kholo|kholiye|chahiye|batao|bataiye|kaise|kahan|kaha|kitna|kitne|hai|hain|nahi|nahin|karna|karo|seva|sevayein|madad|kripya|dhanyavad|namaste|le chalo|jaao|jao)\b/i', $text)) {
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
            'hi-IN' => 'Hindi (written in natural Devanagari script, simple conversational phrasing)',
            'te-IN' => 'Telugu (written in natural Telugu script, simple conversational phrasing)',
            'ta-IN' => 'Tamil (written in natural Tamil script, simple conversational phrasing)',
            default => 'English (Indian English, clear and natural conversational phrasing)',
        };
    }

    public function localizedMessage(string $key, string $effectiveLang): string
    {
        $messages = [
            'not_configured' => [
                'en-IN' => 'The AI assistant is not configured yet. Please set GEMINI_API_KEY in the server environment.',
                'hi-IN' => 'एआई सहायक अभी कॉन्फ़िगर नहीं है। कृपया सर्वर पर GEMINI_API_KEY सेट करें।',
                'te-IN' => 'AI అసిస్టెంట్ ఇంకా కాన్ఫిగర్ చేయబడలేదు. దయచేసి సర్వర్‌లో GEMINI_API_KEY సెట్ చేయండి.',
                'ta-IN' => 'AI உதவியாளர் இன்னும் கட்டமைக்கப்படவில்லை. தயவுசெய்து சர்வரில் GEMINI_API_KEY அமைக்கவும்.',
            ],
            'rate_limited' => [
                'en-IN' => 'The assistant is temporarily unavailable. Please try again later.',
                'hi-IN' => 'सहायक अस्थायी रूप से अनुपलब्ध है। कृपया थोड़ी देर बाद फिर प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ తాత్కాలికంగా అందుబాటులో లేదు. దయచేసి కొద్దిసేపటి తర్వాత మళ్లీ ప్రయత్నించండి.',
                'ta-IN' => 'உதவியாளர் தற்காலிகமாக கிடைக்கவில்லை. தயவுசெய்து சிறிது நேரம் கழித்து மீண்டும் முயற்சிக்கவும்.',
            ],
            'quota_blocked' => [
                'en-IN' => 'The assistant is temporarily unavailable. Please try again later.',
                'hi-IN' => 'सहायक की आज की उपयोग सीमा पूरी हो गई है। कृपया बाद में फिर प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ నేటి వినియోగ పరిమితికి చేరుకుంది. దయచేసి తర్వాత మళ్లీ ప్రయత్నించండి.',
                'ta-IN' => 'உதவியாளரின் இன்றைய பயன்பாட்டு வரம்பு முடிந்துவிட்டது. தயவுசெய்து பிறகு மீண்டும் முயற்சிக்கவும்.',
            ],
            'timeout' => [
                'en-IN' => 'The assistant is taking longer than expected. Please try again.',
                'hi-IN' => 'सहायक को जवाब देने में अपेक्षा से अधिक समय लग रहा है। कृपया फिर से प्रयास करें।',
                'te-IN' => 'అసిస్టెంట్ సమాధానం ఇవ్వడానికి ఎక్కువ సమయం తీసుకుంటోంది. దయచేసి మళ్లీ ప్రయత్నించండి.',
                'ta-IN' => 'உதவியாளர் பதிலளிக்க எதிர்பார்த்ததை விட அதிக நேரம் எடுக்கிறது. தயவுசெய்து மீண்டும் முயற்சிக்கவும்.',
            ],
            'provider_error' => [
                'en-IN' => 'Unable to connect to the assistant right now. Please try again.',
                'hi-IN' => 'अभी सहायक से संपर्क नहीं हो सका। कृपया फिर से प्रयास करें।',
                'te-IN' => 'ప్రస్తుతం అసిస్టెంట్‌ను చేరుకోలేకపోయాము. దయచేసి మళ్లీ ప్రయత్నించండి.',
                'ta-IN' => 'தற்போது உதவியாளருடன் இணைக்க முடியவில்லை. தயவுசெய்து மீண்டும் முயற்சிக்கவும்.',
            ],
            'empty_fallback' => [
                'en-IN' => 'I am not sure how to help with that. Could you rephrase your question?',
                'hi-IN' => 'मैं इस बारे में पूरी तरह निश्चित नहीं हूँ। क्या आप अपना सवाल दूसरे शब्दों में पूछ सकते हैं?',
                'te-IN' => 'దీని గురించి నాకు పూర్తిగా ఖచ్చితంగా తెలియదు. దయచేసి మీ ప్రశ్నను మరో విధంగా అడగగలరా?',
                'ta-IN' => 'இதில் எனக்கு உறுதியாகத் தெரியவில்லை. உங்கள் கேள்வியை வேறு விதமாகக் கேட்க முடியுமா?',
            ],
        ];

        return $messages[$key][$effectiveLang] ?? $messages[$key]['en-IN'] ?? 'Something went wrong.';
    }
}
