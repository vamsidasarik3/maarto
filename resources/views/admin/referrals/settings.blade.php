@extends('layouts.admin')

@section('title', 'Referral Settings & Rules')
@section('page_title', 'Referral Settings & Commission Rules')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <a href="{{ route('admin.referrals.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Back to Overview</a>
</div>

<div class="alert alert-warning d-flex align-items-center gap-2">
    <i class="fa-solid fa-triangle-exclamation"></i>
    <div class="small mb-0">
        <strong>Prospective Application Notice:</strong> Changes to referral commission rules and levels apply prospectively to <strong>new registrations only</strong>. Historical credited commissions are never altered retroactively.
    </div>
</div>

<form method="POST" action="{{ route('admin.referrals.settings.update') }}">
    @csrf
    @method('PUT')

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent"><h3 class="h6 fw-bold mb-0">Programme Configuration</h3></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Referral Code Prefix</label>
                    <input type="text" name="referral_code_prefix" value="{{ old('referral_code_prefix', $settings->referral_code_prefix) }}" class="form-control" required maxlength="10">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Maximum Levels</label>
                    <input type="number" name="maximum_levels" value="{{ old('maximum_levels', $settings->maximum_levels) }}" class="form-control" min="1" max="10" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Commission Trigger</label>
                    <select name="commission_trigger" class="form-select">
                        <option value="registration" @selected($settings->commission_trigger === 'registration')>On Registration (Default)</option>
                        <option value="first_order" @selected($settings->commission_trigger === 'first_order')>On First Order</option>
                    </select>
                </div>
                <div class="col-12 d-flex flex-wrap gap-4 pt-2">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="is_enabled" @checked($settings->is_enabled)>
                        <label class="form-check-label small fw-semibold" for="is_enabled">Enable Referral Programme</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_direct_commission" value="1" id="allow_direct" @checked($settings->allow_direct_commission)>
                        <label class="form-check-label small fw-semibold" for="allow_direct">Allow Direct Commission (Level 1)</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_multilevel_commission" value="1" id="allow_multi" @checked($settings->allow_multilevel_commission)>
                        <label class="form-check-label small fw-semibold" for="allow_multi">Allow Multi-Level Commission</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_referral_checkout_benefit" value="1" id="allow_checkout" @checked($settings->allow_referral_checkout_benefit)>
                        <label class="form-check-label small fw-semibold" for="allow_checkout">Allow Checkout Referral Benefit</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent"><h3 class="h6 fw-bold mb-0">Level-Wise Commission Rules</h3></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Level</th>
                        <th>Commission Type</th>
                        <th>Commission Value (&#8377; / %)</th>
                        <th>Active</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rules as $idx => $rule)
                        <tr>
                            <td class="fw-bold">
                                Level {{ $rule->level }}
                                <input type="hidden" name="rules[{{ $idx }}][level]" value="{{ $rule->level }}">
                            </td>
                            <td>
                                <select name="rules[{{ $idx }}][commission_type]" class="form-select form-select-sm" style="max-width: 180px;">
                                    <option value="fixed" @selected($rule->commission_type === 'fixed')>Fixed (&#8377;)</option>
                                    <option value="percent" @selected($rule->commission_type === 'percent')>Percentage (%)</option>
                                </select>
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" name="rules[{{ $idx }}][commission_value]" value="{{ $rule->commission_value }}" class="form-control form-control-sm" style="max-width: 180px;" required>
                            </td>
                            <td>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="rules[{{ $idx }}][is_active]" value="1" @checked($rule->is_active)>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @can('settings.edit')
        <button type="submit" class="btn btn-primary">Save Referral Settings</button>
    @endcan
</form>
@endsection
