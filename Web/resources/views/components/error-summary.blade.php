{{--
    Form error summary (UX-STANDARDS §6). Lists a bag's errors, takes focus when it appears
    (page load, a re-opened dialog via `autofocus`, or a Livewire re-render), and links each
    message to its field. resources/js/error-summary.js finds the field from the error key
    (`a.b.c` → name="a[b][c]", a wire:model, or an id); `fields` maps a key to an element id
    when the key has no field of its own. Messages with no field stay plain text.
--}}
@props([
    'bag' => 'default',
    'title' => 'Fix the following before continuing',
    'fields' => [],
    'when' => true,
    'id' => null,
])

@php
    $bagErrors = $errors->getBag($bag);
    $summaryId = $id ?? 'error-summary-'.$bag;
    $items = [];
    $seen = [];
    foreach ($bagErrors->messages() as $key => $messages) {
        foreach ($messages as $message) {
            if (isset($seen[$message])) continue;
            $seen[$message] = true;
            $items[] = ['key' => $key, 'target' => $fields[$key] ?? null, 'message' => $message];
        }
    }
@endphp

@if($when && $items !== [])
    <div {{ $attributes->class('error-summary') }} id="{{ $summaryId }}" role="alert" tabindex="-1" autofocus
         aria-labelledby="{{ $summaryId }}-title" data-error-summary>
        <p id="{{ $summaryId }}-title" class="error-summary-title">{{ $title }}</p>
        <ul class="error-summary-list">
            @foreach($items as $item)
                <li><a href="#{{ $item['target'] ?? '' }}" data-error-field="{{ $item['key'] }}" @if($item['target']) data-error-target="{{ $item['target'] }}" @endif>{{ $item['message'] }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
