@php
    $formId = $editing ? 'edit-school-year' : 'create';
    $hasFormErrors = $editing ? (bool) $failedEditYear : old('school_year_form') === 'create' && $errors->any();
    $form = $editing
        ? ['action' => $initialEdit['action'] ?? null, 'method' => 'PUT', 'x-bind:action' => 'edit.action']
        : ['action' => route('dashboard.school-years.workspace.store')];
    $latestStartYear = collect($schoolYears ?? [])->map(fn ($item) => (int) substr($item->label, 0, 4))->max();
    $suggestedStartYear = $latestStartYear ? $latestStartYear + 1 : (int) now()->format('Y');
    $labelPlaceholder = $suggestedStartYear.'-'.($suggestedStartYear + 1);
@endphp
<x-modal :id="$formId"
         :title="$editing ? 'Edit school year' : 'New school year'"
         :form="$form"
         :open-on-load="$hasFormErrors">
    @if($editing)
        <x-slot:subtitle><span x-text="edit.subject">{{ $initialEdit['subject'] ?? '' }}</span></x-slot:subtitle>
    @endif

    @if($hasFormErrors)
        <x-error-summary :id="'error-summary-'.$formId" title="The school year was not saved." :x-show="$editing ? 'showEditErrors' : null" />
    @endif
    <input type="hidden" name="school_year_form" value="{{ $editing ? ($initialEdit['formId'] ?? '') : 'create' }}"
           @if($editing) x-bind:value="edit.formId" @endif>
    <div>
        <label for="{{ $formId }}-label" class="form-label">Label</label>
        <input id="{{ $formId }}-label" class="form-input w-full @if(!$editing && $hasFormErrors && $errors->has('label')) form-input-error @endif"
               @if($editing)
                   x-model="edit.label"
                   @if($hasFormErrors && $errors->has('label')) x-bind:class="{ 'form-input-error': showEditErrors }" x-bind:aria-invalid="showEditErrors" @endif
               @elseif($hasFormErrors && $errors->has('label'))
                   aria-invalid="true"
               @endif
               name="label" value="{{ $hasFormErrors ? old('label') : '' }}"
               placeholder="{{ $labelPlaceholder }}" pattern="[0-9]{4}-[0-9]{4}" required @unless($hasFormErrors) autofocus @endunless>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach(['starts_on' => ['start', 'Starts on', 'startsOn'], 'ends_on' => ['end', 'Ends on', 'endsOn']] as $field => [$suffix, $label, $property])
            <div>
                <label for="{{ $formId }}-{{ $suffix }}" class="form-label">{{ $label }}</label>
                <input id="{{ $formId }}-{{ $suffix }}" class="form-input w-full @if(!$editing && $hasFormErrors && $errors->has($field)) form-input-error @endif"
                       @if($editing)
                           x-model="edit.{{ $property }}"
                           @if($hasFormErrors && $errors->has($field)) x-bind:class="{ 'form-input-error': showEditErrors }" x-bind:aria-invalid="showEditErrors" @endif
                       @elseif($hasFormErrors && $errors->has($field))
                           aria-invalid="true"
                       @endif
                       type="date" name="{{ $field }}" value="{{ $hasFormErrors ? old($field) : '' }}" required>
            </div>
        @endforeach
    </div>
    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create draft' }}</button>
    </x-slot:footer>
</x-modal>
