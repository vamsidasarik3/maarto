@extends('layouts.customer')

@section('title', 'Complete Your Profile — Maarto')

@section('portal_content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="maarto-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge badge-maarto-green">Mobile Verified</span>
                    <span class="small text-muted fw-semibold">Optional</span>
                </div>

                <h1 class="h4 fw-bold mb-1">Welcome to Maarto!</h1>
                <p class="small text-muted mb-4">
                    Your mobile number <strong>{{ $customer->phone }}</strong> is verified.
                    You can optionally complete your profile now or skip and update it later in My Profile.
                </p>

                <form action="{{ route('onboarding.store') }}" method="POST" enctype="multipart/form-data" id="onboardingForm">
                    @csrf

                    <div class="mb-3 d-flex align-items-center gap-3">
                        <div class="flex-shrink-0">
                            @if($customer->profile_image || $customer->avatar)
                                <img src="{{ $customer->avatar_url }}" alt="Profile preview" id="onboardingAvatarPreview" class="rounded-circle object-fit-cover border" style="width: 64px; height: 64px;">
                            @else
                                <span id="onboardingAvatarPlaceholder" class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white" style="width: 64px; height: 64px; background: var(--maarto-orange, #FB7F2D); font-size: 1.25rem;">
                                    {{ $customer->initials }}
                                </span>
                                <img src="" alt="Profile preview" id="onboardingAvatarPreview" class="rounded-circle object-fit-cover border d-none" style="width: 64px; height: 64px;">
                            @endif
                        </div>
                        <div class="flex-grow-1">
                            <label for="profile_image" class="form-label small fw-semibold mb-1">Profile Image <span class="text-muted fw-normal">(Optional)</span></label>
                            <input type="file" name="profile_image" id="profile_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm @error('profile_image') is-invalid @enderror">
                            @error('profile_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="name" class="form-label fw-medium">Full Name <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" name="name" id="name"
                               value="{{ old('name', $customer->hasCustomName() ? $customer->name : '') }}"
                               class="form-control @error('name') is-invalid @enderror"
                               placeholder="Enter your full name">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label fw-medium">Email Address <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="email" name="email" id="email"
                               value="{{ old('email', $customer->display_email) }}"
                               class="form-control @error('email') is-invalid @enderror"
                               placeholder="you@example.com">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="default_city" class="form-label fw-medium">City <span class="text-muted fw-normal">(Optional)</span></label>
                            <input type="text" name="default_city" id="default_city"
                                   value="{{ old('default_city', $customer->default_city) }}"
                                   class="form-control @error('default_city') is-invalid @enderror"
                                   placeholder="e.g. Hyderabad">
                            @error('default_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="gender" class="form-label fw-medium">Gender <span class="text-muted fw-normal">(Optional)</span></label>
                            <select name="gender" id="gender" class="form-select @error('gender') is-invalid @enderror">
                                <option value="">Prefer not to say</option>
                                <option value="male" @selected(old('gender', $customer->gender) === 'male')>Male</option>
                                <option value="female" @selected(old('gender', $customer->gender) === 'female')>Female</option>
                                <option value="other" @selected(old('gender', $customer->gender) === 'other')>Other</option>
                            </select>
                            @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="date_of_birth" class="form-label fw-medium">Date of Birth <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="date" name="date_of_birth" id="date_of_birth"
                               value="{{ old('date_of_birth', optional($customer->date_of_birth)->format('Y-m-d')) }}"
                               class="form-control @error('date_of_birth') is-invalid @enderror">
                        @error('date_of_birth')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-maarto-primary btn-pill">
                            Save &amp; Continue <i class="fa-solid fa-check ms-2"></i>
                        </button>
                    </div>
                </form>

                <form action="{{ route('onboarding.store') }}" method="POST" class="mt-2 d-grid">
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
(function () {
    const fileInput = document.getElementById('profile_image');
    const preview = document.getElementById('onboardingAvatarPreview');
    const placeholder = document.getElementById('onboardingAvatarPlaceholder');
    if (fileInput && preview) {
        fileInput.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.classList.remove('d-none');
                if (placeholder) placeholder.classList.add('d-none');
            };
            reader.readAsDataURL(file);
        });
    }
})();
</script>
@endpush
