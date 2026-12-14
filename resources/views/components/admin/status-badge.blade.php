@props(['status'])
@if($status === 'active')
    <span class="badge badge-soft-success rounded-pill px-2 py-1">
        <i class="fa-solid fa-circle me-1 status-dot"></i>Active
    </span>
@elseif($status === 'suspended')
    <span class="badge badge-soft-warning rounded-pill px-2 py-1">
        <i class="fa-solid fa-ban me-1 status-dot"></i>Suspended
    </span>
@else
    <span class="badge badge-soft-danger rounded-pill px-2 py-1">
        <i class="fa-solid fa-circle me-1 status-dot"></i>Inactive
    </span>
@endif
