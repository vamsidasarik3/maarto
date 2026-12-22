@extends('layouts.public')

@section('content')
<section class="maarto-portal-section">
    <div class="container maarto-container">
        {{-- Mobile collapsible menu bar --}}
        <div class="d-lg-none mb-3">
            <div class="d-flex justify-content-between align-items-center bg-white rounded-4 p-3 border shadow-sm">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="maarto-stat-icon" style="width: 36px; height: 36px;">
                        <i class="fa-regular fa-user"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="fw-bold small text-truncate">@yield('title', 'Customer Account')</div>
                        <div class="small text-muted text-truncate">{{ auth('web')->user()?->name }}</div>
                    </div>
                </div>
                <button class="btn btn-brand-teal btn-pill-sm" type="button" data-bs-toggle="collapse" data-bs-target="#mobileAccountMenu" aria-expanded="false" aria-controls="mobileAccountMenu">
                    <i class="fa-solid fa-bars me-1"></i>Account Menu
                </button>
            </div>
            <div class="collapse mt-2" id="mobileAccountMenu">
                @include('customer.partials.sidebar')
            </div>
        </div>

        <div class="row g-4 align-items-start">
            <aside class="d-none d-lg-block col-lg-3">
                @include('customer.partials.sidebar')
            </aside>

            <div class="col-12 col-lg-9">
                @include('admin.partials.flash-messages')
                @yield('portal_content')
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
$(function () {
    $(document).on('click', '.maarto-copy-btn', function () {
        var $btn = $(this);
        var text = $btn.attr('data-copy-text') || '';
        if (!text) return;

        var showFeedback = function () {
            var orig = $btn.data('orig-html') || $btn.html();
            $btn.data('orig-html', orig);
            $btn.html('<i class="fa-solid fa-check me-1"></i>Copied!');
            setTimeout(function () { $btn.html(orig); }, 1600);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(showFeedback);
        } else {
            var $tmp = $('<textarea>').val(text).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            showFeedback();
        }
    });
});
</script>
@endpush
