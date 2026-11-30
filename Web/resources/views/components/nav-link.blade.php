@props(['href', 'active' => false, 'label'])
<a href="{{ $href }}" @class(['sidebar-link', 'sidebar-link-active' => $active]) @if($active) aria-current="page" @endif>
    {{ $slot }}
    <span class="flex-1">{{ $label }}</span>
    {{ $badge ?? '' }}
</a>
