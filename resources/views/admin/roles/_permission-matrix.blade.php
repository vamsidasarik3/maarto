<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <h6 class="fw-bold mb-0">Permission Assignment Matrix</h6>
        <span class="badge badge-soft-primary" id="selectedPermissionsCount">{{ count($selectedPermissions) }} selected</span>
    </div>
    <div class="form-check">
        <input class="form-check-input" type="checkbox" id="selectAllPermissions">
        <label class="form-check-label small fw-semibold" for="selectAllPermissions">Select All Permissions</label>
    </div>
</div>

<div class="row g-3">
    @foreach($groupedPermissions as $module => $perms)
        @php $moduleLabel = ucwords(str_replace('_', ' ', $module)); @endphp
        <div class="col-12 col-md-6 col-xl-4">
            <div class="permission-module-card">
                <div class="permission-module-header">
                    <span class="fw-semibold small text-uppercase">{{ $moduleLabel }}</span>
                    <div class="form-check mb-0">
                        <input class="form-check-input module-select-all" type="checkbox"
                               data-module="{{ $module }}" id="mod_{{ $module }}">
                        <label class="form-check-label small" for="mod_{{ $module }}">All</label>
                    </div>
                </div>
                <div class="permission-module-body">
                    @foreach($perms as $perm)
                        @php
                            $action = explode('.', $perm->name)[1] ?? $perm->name;
                            $actionLabel = ucwords(str_replace('_', ' ', $action));
                        @endphp
                        <div class="form-check mb-2">
                            <input class="form-check-input permission-checkbox" type="checkbox"
                                   name="permissions[]" value="{{ $perm->name }}"
                                   data-module="{{ $module }}"
                                   id="perm_{{ $perm->id }}"
                                   @checked(in_array($perm->name, $selectedPermissions))>
                            <label class="form-check-label small" for="perm_{{ $perm->id }}">
                                <span class="fw-medium">{{ $actionLabel }}</span>
                                <span class="text-meta d-block">{{ $perm->name }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>
