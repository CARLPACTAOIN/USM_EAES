@php
    $label = $count > 99 ? '99+' : (string) $count;
@endphp

<span wire:poll.30s>
    @if($count > 0)
        @if($type === 'unread')
            <span class="sidebar-count-badge sidebar-count-unread" aria-label="{{ $count }} unread notifications">{{ $label }}</span>
        @else
            <span class="sidebar-count-badge sidebar-count-warning" aria-label="{{ $count }} {{ $count === 1 ? 'item' : 'items' }} waiting for you">{{ $label }}</span>
        @endif
    @endif
</span>
