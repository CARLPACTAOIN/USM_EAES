@props(['field', 'label', 'type' => 'text', 'value' => null, 'autocomplete' => null, 'name' => null, 'help' => null])

@php
    $id = 'participant-'.str_replace(['_', '.'], '-', $field);
    $message = $errors->first($field) ?: ($field === 'supporting_document' ? $errors->first('ppa_softcopy') : '');
    $input = old($field, $value);
    $input = is_scalar($input) ? $input : '';
    $describedBy = trim(($help ? $id.'-help ' : '').($message ? $id.'-error' : ''));
    $control = $attributes->class(['form-input'])->merge([
        'id' => $id,
        'name' => $name ?? $field,
        'aria-invalid' => $message ? 'true' : null,
        'aria-describedby' => $describedBy ?: null,
    ]);
@endphp
<div>
    <div class="flex items-start gap-2">
        <label class="form-label" for="{{ $id }}">{{ $label }}</label>
        {{ $slot }}
    </div>
    @if($type === 'textarea')
        <textarea {{ $control }} rows="3">{{ $input }}</textarea>
    @elseif($type === 'file')
        <input {{ $control }} type="file">
    @else
        <input {{ $control }} type="{{ $type }}" value="{{ $input }}"
            @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if($type === 'number') min="0" step="{{ $field === 'budget_cost' ? '0.01' : '1' }}" @endif>
    @endif
    @if($help)
        <p id="{{ $id }}-help" class="mt-1 text-sm text-(--color-text-secondary)">{{ $help }}</p>
    @endif
    @if($message)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-(--color-destructive)">{{ $message }}</p>
    @endif
</div>
