<ul class="list-unstyled ps-3 border-start ms-2 mb-0">
    @foreach($nodes as $node)
        @php $hasChildren = !empty($node['children']); @endphp
        <li class="py-2">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 rounded-3 bg-light border">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    @if($hasChildren)
                        <button class="btn btn-sm btn-outline-secondary rounded-circle px-2 py-0"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#tree-node-{{ $node['id'] }}"
                                aria-expanded="true">
                            <i class="fa-solid fa-chevron-down" style="font-size: 0.7rem;"></i>
                        </button>
                    @else
                        <span class="badge rounded-pill text-bg-light border"><i class="fa-regular fa-user"></i></span>
                    @endif
                    <div class="min-w-0">
                        <div class="fw-semibold small text-truncate">{{ $node['name'] }}</div>
                        <div class="text-muted" style="font-size: 0.75rem;">Joined {{ $node['registered_at'] ?? 'N/A' }}</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span class="badge rounded-pill text-bg-info text-white">Level {{ $node['level'] }}</span>
                    <span class="badge rounded-pill {{ $node['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($node['status']) }}</span>
                </div>
            </div>
            @if($hasChildren)
                <div class="collapse show mt-2" id="tree-node-{{ $node['id'] }}">
                    @include('customer.partials.referral-tree-branch', ['nodes' => $node['children']])
                </div>
            @endif
        </li>
    @endforeach
</ul>
