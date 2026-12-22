@extends('layouts.customer')

@section('title', 'Welcome to Maarto')

@section('portal_content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="maarto-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge badge-soft-primary">Quick Onboarding</span>
                    <span class="small text-muted fw-medium" id="onboardingStepLabel">Step 1 of 2</span>
                </div>
                <div class="progress mb-3" style="height: 6px;">
                    <div class="progress-bar bg-primary" id="onboardingProgressBar" role="progressbar" style="width: 50%;" aria-valuenow="50" aria-valuemin="0" aria-valuemax="100"></div>
                </div>

                <h1 class="h4 fw-bold mb-1">Welcome to Maarto, {{ $customer->name ?: 'Friend' }}!</h1>
                <p class="small text-muted mb-4">Tell us a few quick details so we can personalize home services and products near you.</p>

                <form action="{{ route('onboarding.store') }}" method="POST" id="onboardingForm">
                    @csrf

                    <div class="onboarding-step" data-step="1">
                        <div class="mb-3">
                            <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="name" value="{{ old('name', $customer->name) }}"
                                   class="form-control @error('name') is-invalid @enderror" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        @if(str_ends_with((string) $customer->email, '@phone.maarto.local'))
                            <div class="mb-3">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email') }}"
                                       class="form-control @error('email') is-invalid @enderror" placeholder="you@example.com" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endif

                        <div class="d-grid mt-4">
                            <button type="button" class="btn btn-primary btn-pill" id="onboardingNextBtn">
                                Next: Your City <i class="fa-solid fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>

                    <div class="onboarding-step d-none" data-step="2">
                        <div class="mb-4">
                            <label for="default_city" class="form-label fw-medium">Your City <span class="text-danger">*</span></label>
                            <input type="text" name="default_city" id="default_city" value="{{ old('default_city', $customer->default_city) }}"
                                   class="form-control @error('default_city') is-invalid @enderror" placeholder="e.g. Bengaluru, Hyderabad, Pune" required>
                            @error('default_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light border btn-pill flex-shrink-0" id="onboardingPrevBtn">
                                <i class="fa-solid fa-arrow-left me-1"></i>Previous
                            </button>
                            <button type="submit" class="btn btn-primary btn-pill flex-grow-1">
                                Save &amp; Explore Services <i class="fa-solid fa-check ms-2"></i>
                            </button>
                        </div>
                    </div>
                </form>

                <form action="{{ route('onboarding.store') }}" method="POST" class="mt-3 d-grid">
                    @csrf
                    <input type="hidden" name="skip" value="1">
                    <button type="submit" class="btn btn-link text-muted btn-sm text-decoration-none">
                        Skip for Now
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function ($) {
    const STORAGE_KEY = 'maarto_onboarding_step';
    let currentStep = parseInt(sessionStorage.getItem(STORAGE_KEY) || '1', 10);
    if (![1, 2].includes(currentStep)) currentStep = 1;

    @if($errors->has('default_city'))
        currentStep = 2;
    @elseif($errors->has('name') || $errors->has('email'))
        currentStep = 1;
    @endif

    function renderStep(step) {
        currentStep = step;
        sessionStorage.setItem(STORAGE_KEY, String(step));
        $('.onboarding-step').addClass('d-none');
        $('.onboarding-step[data-step="' + step + '"]').removeClass('d-none');
        $('#onboardingStepLabel').text('Step ' + step + ' of 2');
        $('#onboardingProgressBar').css('width', (step * 50) + '%').attr('aria-valuenow', step * 50);
    }

    $('#onboardingNextBtn').on('click', function () {
        const nameInput = document.getElementById('name');
        const emailInput = document.getElementById('email');
        if (nameInput && !nameInput.checkValidity()) {
            nameInput.reportValidity();
            return;
        }
        if (emailInput && !emailInput.checkValidity()) {
            emailInput.reportValidity();
            return;
        }
        renderStep(2);
    });

    $('#onboardingPrevBtn').on('click', function () {
        renderStep(1);
    });

    $('#onboardingForm').on('submit', function () {
        sessionStorage.removeItem(STORAGE_KEY);
    });

    renderStep(currentStep);
})(jQuery);
</script>
@endpush
