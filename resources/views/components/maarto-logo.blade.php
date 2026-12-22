@props([
    'variant' => 'light', // 'light' on dark/teal surfaces, 'dark' on white surfaces
    'size' => 'md',       // 'sm' | 'md' | 'lg'
    'tagline' => null,
])

@php
    $isLight = $variant === 'light';
    $boxSize = match ($size) {
        'sm' => 32,
        'lg' => 46,
        default => 38,
    };
    $wordClass = match ($size) {
        'sm' => 'fs-6',
        'lg' => 'fs-3',
        default => 'fs-5',
    };
@endphp

<span {{ $attributes->merge(['class' => 'maarto-logo d-inline-flex align-items-center gap-2']) }}>
    <svg class="maarto-logo-svg flex-shrink-0" width="{{ $boxSize }}" height="{{ $boxSize }}" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        @if($isLight)
            <rect width="48" height="48" rx="14" fill="rgba(255, 255, 255, 0.14)" stroke="rgba(255, 255, 255, 0.24)" stroke-width="1.5"/>
            <path d="M10.5 21.5L24 11L37.5 21.5" stroke="#F8CF45" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M14.5 35V22.5L24 29.5L33.5 22.5V35" stroke="#FFFFFF" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="24" cy="18.5" r="2.2" fill="#F8CF45"/>
        @else
            <rect width="48" height="48" rx="14" fill="#0F5F57"/>
            <path d="M10.5 21.5L24 11L37.5 21.5" stroke="#F8CF45" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M14.5 35V22.5L24 29.5L33.5 22.5V35" stroke="#FFFFFF" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="24" cy="18.5" r="2.2" fill="#F8CF45"/>
        @endif
    </svg>
    <span class="d-flex flex-column lh-1 text-start">
        <span class="maarto-logo-wordmark fw-bold {{ $wordClass }}" style="color: {{ $isLight ? '#FFFFFF' : 'var(--maarto-dark-text, #10272E)' }}; font-family: var(--maarto-heading-font, 'Manrope', sans-serif); letter-spacing: -0.03em;">
            {{ config('app.name', 'Maarto') }}
        </span>
        @if($tagline)
            <span class="mt-1" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; color: {{ $isLight ? 'rgba(255,255,255,0.75)' : 'var(--maarto-muted-text, #51666D)' }};">
                {{ $tagline }}
            </span>
        @endif
    </span>
</span>
