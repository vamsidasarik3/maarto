@props([
    'variant' => 'wordmark', // 'wordmark' (header/compact), 'tagline' (footer/auth), or legacy 'light'/'dark'
    'size' => 'md',          // 'sm' | 'md' | 'lg'
    'tagline' => null,       // Optional: pass 'show' or text to use the official tagline artwork
])

@php
    $useTaglineAsset = $variant === 'tagline' || ($tagline === 'Home Service & Spare Parts Eco System');
    $src = $useTaglineAsset
        ? asset('assets/images/brand/maarto-logo-tagline.png')
        : asset('assets/images/brand/maarto-logo.png');

    $sizeClass = match ($size) {
        'sm' => 'maarto-brand-logo-img--sm',
        'lg' => 'maarto-brand-logo-img--lg',
        default => 'maarto-brand-logo-img--md',
    };

    $alt = $useTaglineAsset
        ? 'Maarto — Home Service & Spare Parts Eco System'
        : 'Maarto';
@endphp

<span {{ $attributes->merge(['class' => 'maarto-logo d-inline-flex flex-column align-items-start justify-content-center']) }}>
    <img src="{{ $src }}"
         alt="{{ $alt }}"
         class="maarto-brand-logo-img {{ $useTaglineAsset ? 'maarto-brand-logo-img--tagline' : '' }} {{ $sizeClass }}"
         loading="eager"
         decoding="async">
    @if(! $useTaglineAsset && $tagline)
        <span class="mt-1" style="font-size: 0.65rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--maarto-text-secondary, #737373); line-height: 1.1;">
            {{ $tagline }}
        </span>
    @endif
</span>
