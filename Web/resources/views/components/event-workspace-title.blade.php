@props(['event'])
@php($url = app(\App\Services\EventAccessGuard::class)->workspaceUrl($event, auth()->user()))
@if($url)
    <a {{ $attributes->class('text-link') }} href="{{ $url }}">{{ $event->title }}</a>
@else
    <span {{ $attributes }}>{{ $event->title }}</span>
@endif
