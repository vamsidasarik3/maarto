@extends('layouts.public')

@section('content')
<section class="maarto-auth-section">
    <div class="container maarto-container">
        <div class="row justify-content-center align-items-start g-4">
            <div class="@yield('auth_col_class', 'col-12 col-md-9 col-lg-5')">
                <div class="maarto-auth-card fade-up">
                    <div class="text-center mb-4">
                        <a href="{{ route('home') }}" class="d-inline-flex justify-content-center text-decoration-none mb-3">
                            <x-maarto-logo variant="tagline" size="lg" />
                        </a>
                        <h1 class="h4 fw-bold mb-1">@yield('heading', 'Customer Account')</h1>
                        <p class="small text-muted mb-0">@yield('subtitle', 'Customer Portal')</p>
                    </div>

                    @include('admin.partials.flash-messages')

                    @yield('auth_content')
                </div>
            </div>

            @hasSection('auth_side')
                <div class="col-12 col-md-9 col-lg-4">
                    @yield('auth_side')
                </div>
            @endif
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
$(function () {
    // Submit loading state while preserving native form submission & bfcache back button.
    $('.maarto-auth-form').on('submit', function () {
        var $btn = $(this).find('button[type="submit"]').first();
        if (!$btn.length || $btn.prop('disabled')) {
            return;
        }
        var loadingText = $btn.data('loading-text') || 'Please wait...';
        $btn.data('original-html', $btn.html());
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>' + loadingText);
    });

    $(window).on('pageshow', function () {
        $('.maarto-auth-form button[type="submit"]').each(function () {
            var $btn = $(this);
            var original = $btn.data('original-html');
            if (original) {
                $btn.prop('disabled', false).html(original);
            }
        });
    });

    // Password strength indicator for registration & password reset.
    $('[data-password-strength]').on('input', function () {
        var val = $(this).val() || '';
        var targetFill = $($(this).data('strength-fill'));
        var targetText = $($(this).data('strength-text'));
        if (!targetFill.length || !targetText.length) {
            return;
        }

        var score = 0;
        if (val.length >= 8) score++;
        if (/[A-Za-z]/.test(val) && /\d/.test(val)) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val) && val.length >= 10) score++;

        targetFill.removeClass('is-weak is-fair is-good is-strong');

        if (!val.length) {
            targetFill.css('width', '0%');
            targetText.text('Minimum 8 characters with letters and numbers.');
        } else if (score <= 1) {
            targetFill.css('width', '25%').addClass('is-weak');
            targetText.text('Weak password — add uppercase letters, numbers, or symbols.');
        } else if (score === 2) {
            targetFill.css('width', '55%').addClass('is-fair');
            targetText.text('Fair password — almost there.');
        } else if (score === 3) {
            targetFill.css('width', '80%').addClass('is-good');
            targetText.text('Good password strength.');
        } else {
            targetFill.css('width', '100%').addClass('is-strong');
            targetText.text('Strong password.');
        }
    });

    // Clipboard helper for demo credential buttons.
    $(document).on('click', '.maarto-copy-btn', function () {
        var $btn = $(this);
        var text = $btn.attr('data-copy-text') || '';
        if (!text) {
            return;
        }

        var showFeedback = function () {
            var original = $btn.data('original-html') || $btn.html();
            $btn.data('original-html', original);
            $btn.html('<i class="fa-solid fa-check me-1"></i>Copied');
            setTimeout(function () {
                $btn.html(original);
            }, 1600);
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
