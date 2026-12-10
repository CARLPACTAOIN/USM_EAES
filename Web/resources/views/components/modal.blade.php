{{--
    Modal shell (UX-STANDARDS §5, P2-06). Header with title, optional subject line and close button;
    a scrolling body; a pinned footer. Behavior lives in resources/js/modal.js:
    first field focused on open, focus returned to the trigger, Esc or backdrop asks before
    discarding changes, `data-modal-close` closes, `open-modal` / `close-modal` window events
    (Livewire `$this->dispatch('open-modal', id: ...)`), and `open-on-load` re-opens after a server error.

    `form` makes the panel a form: an attribute array such as
    ['action' => route(...), 'method' => 'PUT', 'enctype' => 'multipart/form-data', 'x-on:submit' => '...'].
    A method other than GET or POST is sent as `_method`. Slots: default (body), `footer` (actions,
    secondary first), `footerStart` (left side of the footer, such as a note).
--}}
@props([
    'id',
    'title',
    'subtitle' => null,
    'kicker' => null,
    'size' => 'sm',
    'form' => null,
    'openOnLoad' => false,
    'bodyClass' => 'space-y-4',
    'closeLabel' => 'Close',
])

@php
    $formAttributes = null;
    $spoofMethod = null;
    if (is_array($form)) {
        $method = strtoupper($form['method'] ?? 'POST');
        $spoofMethod = in_array($method, ['GET', 'POST'], true) ? null : $method;
        $formAttributes = new \Illuminate\View\ComponentAttributeBag(array_merge($form, [
            'method' => $method === 'GET' ? 'GET' : 'POST',
        ]));
    }
    $sizeClass = match ($size) { 'sm' => 'modal-sm', 'md' => 'modal-md', default => null };
@endphp

<dialog id="{{ $id }}"
        {{ $attributes->class(['proposal-modal', $sizeClass]) }}
        aria-labelledby="{{ $id }}-title"
        @if($subtitle) aria-describedby="{{ $id }}-subtitle" @endif
        data-modal
        @if($openOnLoad) data-modal-open-on-load @endif
        wire:ignore.self>
    @if($formAttributes)
        <form {{ $formAttributes->class('proposal-modal-form') }}>
            @unless($formAttributes->get('method') === 'GET')
                @csrf
            @endunless
            @if($spoofMethod)
                @method($spoofMethod)
            @endif
    @else
        <div class="proposal-modal-form">
    @endif
        <div class="proposal-modal-header">
            <div class="min-w-0">
                @if($kicker)<p class="proposal-modal-kicker">{{ $kicker }}</p>@endif
                <h2 id="{{ $id }}-title" class="proposal-modal-title">{{ $title }}</h2>
                @if($subtitle)<p id="{{ $id }}-subtitle" class="proposal-modal-subtitle">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" class="btn-icon btn-ghost" data-modal-close aria-label="{{ $closeLabel }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="proposal-modal-body {{ $bodyClass }}">
            {{ $slot }}
        </div>
        @if(isset($footer) || isset($footerStart))
            <div class="proposal-modal-footer">
                @isset($footerStart)<div>{{ $footerStart }}</div>@endisset
                <div class="proposal-footer-actions">{{ $footer ?? '' }}</div>
            </div>
        @endif
    @if($formAttributes)
        </form>
    @else
        </div>
    @endif
</dialog>
