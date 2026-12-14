@props(['label', 'value', 'icon' => 'fa-chart-simple', 'color' => 'primary', 'href' => null])
@php
    $colorClasses = [
        'primary' => 'bg-primary-subtle text-primary',
        'success' => 'bg-success-subtle text-success',
        'danger' => 'bg-danger-subtle text-danger',
        'warning' => 'bg-warning-subtle text-warning',
        'info' => 'bg-info-subtle text-info',
        'secondary' => 'bg-secondary-subtle text-secondary',
    ];
    $iconClass = $colorClasses[$color] ?? $colorClasses['primary'];
    $accentModifier = array_key_exists($color, $colorClasses) ? "stat-card--{$color}" : 'stat-card--primary';
@endphp
<div class="card stat-card {{ $accentModifier }} h-100">
    <div class="card-body d-flex align-items-center justify-content-between gap-3">
        <div>
            <div class="stat-label mb-1">{{ $label }}</div>
            <div class="stat-value">{{ $value }}</div>
            @if($href)
                <a href="{{ $href }}" class="small text-decoration-none mt-1 d-inline-flex align-items-center gap-1 fw-medium">
                    <span>View details</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            @endif
        </div>
        <div class="stat-icon {{ $iconClass }}">
            <i class="fa-solid {{ $icon }}"></i>
        </div>
    </div>
</div>
