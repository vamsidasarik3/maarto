@props([
    'addresses',
    'customer',
    'selectedId' => null,
    'fieldName' => 'address_id',
])

@php
    $defaultId = $selectedId ?? $addresses->firstWhere('is_default', true)?->id ?? $addresses->first()?->id;
    $uid = 'addrSel_' . \Illuminate\Support\Str::random(6);
@endphp

<div class="maarto-address-selector" id="{{ $uid }}">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <label class="form-label small fw-semibold mb-0">Select Delivery / Service Address <span class="text-danger">*</span></label>
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" style="color: var(--maarto-brand);"
                data-bs-toggle="collapse" data-bs-target="#{{ $uid }}_newForm" aria-expanded="false">
            <i class="fa-solid fa-plus me-1"></i>Add New Address
        </button>
    </div>

    <div class="d-grid gap-2 mb-2" data-addr-list>
        @forelse($addresses as $addr)
            <label class="border rounded-3 p-2 px-3 d-flex align-items-start gap-2 bg-white" style="cursor: pointer;">
                <input type="radio" name="{{ $fieldName }}" value="{{ $addr->id }}"
                       class="form-check-input mt-1" @checked((string) old($fieldName, $defaultId) === (string) $addr->id) required>
                <div class="small min-w-0 flex-grow-1">
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <span class="badge rounded-pill text-bg-light border">{{ $addr->label }}</span>
                        @if($addr->is_default)
                            <span class="badge rounded-pill" style="background-color: rgba(16,158,28,0.12); color: var(--maarto-green);">Default</span>
                        @endif
                        <strong class="ms-1">{{ $addr->recipient_name }}</strong>
                        <span class="text-muted">&middot; {{ $addr->phone }}</span>
                    </div>
                    <div class="text-muted mt-1">{{ $addr->formatted_address }}</div>
                </div>
            </label>
        @empty
            <div class="alert alert-warning small py-2 mb-0" data-addr-empty>
                No saved addresses yet. Click <strong>+ Add New Address</strong> above to add one without leaving this page.
            </div>
        @endforelse
    </div>

    {{-- Inline New Address Form (AJAX, preserves outer booking/checkout form state) --}}
    <div class="collapse border rounded-4 p-3 mt-2 bg-light" id="{{ $uid }}_newForm">
        <div class="fw-semibold small mb-2">New Address Details</div>
        <div class="alert alert-danger small py-1 px-2 d-none" data-inline-addr-error></div>
        <div data-inline-addr-fields>
            <div class="row g-2 mb-2">
                <div class="col-4">
                    <select class="form-select form-select-sm" data-ia-label>
                        <option value="Home">Home</option>
                        <option value="Work">Work</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="col-4">
                    <input type="text" class="form-control form-control-sm" data-ia-recipient value="{{ $customer?->name }}" placeholder="Contact Name">
                </div>
                <div class="col-4">
                    <input type="text" class="form-control form-control-sm" data-ia-phone value="{{ $customer?->phone }}" placeholder="Mobile Number">
                </div>
            </div>

            <x-location-picker
                :showAddressFields="true"
                :required="false"
                addressFieldName="inline_address_line_1"
                :initialCity="$customer?->default_city ?? ''"
            />

            <div class="d-flex justify-content-end gap-2 mt-2">
                <button type="button" class="btn btn-light border btn-sm rounded-pill" data-bs-toggle="collapse" data-bs-target="#{{ $uid }}_newForm">Cancel</button>
                <button type="button" class="btn btn-brand-teal btn-sm rounded-pill px-3" data-inline-addr-save data-store-url="{{ route('addresses.store') }}">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save &amp; Select
                </button>
            </div>
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script>
    $(function () {
        $(document).on('click', '[data-inline-addr-save]', function () {
            const $btn = $(this);
            const $wrap = $btn.closest('.maarto-address-selector');
            const $box = $btn.closest('[data-inline-addr-fields]');
            const $err = $wrap.find('[data-inline-addr-error]');

            $err.addClass('d-none').text('');
            $btn.prop('disabled', true);

            const payload = {
                _token: $('meta[name="csrf-token"]').attr('content'),
                label: $box.find('[data-ia-label]').val(),
                recipient_name: $box.find('[data-ia-recipient]').val(),
                phone: $box.find('[data-ia-phone]').val(),
                address_line_1: $box.find('[data-lp-line1]').val(),
                address_line_2: $box.find('input[name="address_line_2"]').val(),
                landmark: $box.find('input[name="landmark"]').val(),
                locality: $box.find('[data-lp-locality]').val(),
                city: $box.find('[data-lp-city]').val(),
                state: $box.find('[data-lp-state]').val(),
                postal_code: $box.find('[data-lp-postal]').val(),
                country: $box.find('[data-lp-country]').val() || 'India',
                latitude: $box.find('[data-lp-lat]').val(),
                longitude: $box.find('[data-lp-lng]').val(),
                place_id: $box.find('[data-lp-place-id]').val(),
                is_default: $wrap.find('input[type="radio"]').length === 0 ? 1 : 0
            };

            $.ajax({
                url: $btn.data('store-url'),
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                data: payload
            }).done(function (res) {
                if (res && res.address) {
                    const a = res.address;
                    $wrap.find('[data-addr-empty]').remove();
                    const radioName = $wrap.find('input[type="radio"]').first().attr('name') || 'address_id';
                    const html = '<label class="border rounded-3 p-2 px-3 d-flex align-items-start gap-2 bg-white" style="cursor:pointer;">' +
                        '<input type="radio" name="' + radioName + '" value="' + a.id + '" class="form-check-input mt-1" checked required>' +
                        '<div class="small min-w-0 flex-grow-1">' +
                            '<div class="d-flex flex-wrap align-items-center gap-1">' +
                                '<span class="badge rounded-pill text-bg-light border"></span>' +
                                '<strong class="ms-1"></strong>' +
                                '<span class="text-muted"></span>' +
                            '</div>' +
                            '<div class="text-muted mt-1"></div>' +
                        '</div></label>';
                    const $el = $(html);
                    $el.find('.badge').text(a.label);
                    $el.find('strong').text(a.recipient_name);
                    $el.find('span.text-muted').text(' · ' + a.phone);
                    $el.find('div.text-muted').text(a.formatted_address);
                    $wrap.find('[data-addr-list]').prepend($el);
                    $wrap.find('.collapse').collapse('hide');
                }
            }).fail(function (xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Please complete all required address fields.';
                $err.removeClass('d-none').text(msg);
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });
    });
    </script>
    @endpush
@endonce
