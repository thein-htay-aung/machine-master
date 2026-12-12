@php
    $badgeClass = match ($status) {
        'open' => 'bg-secondary',
        'in_progress' => 'bg-warning text-dark',
        'completed' => 'bg-success',
        default => 'bg-secondary',
    };
@endphp
<span class="badge {{ $badgeClass }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</span>
