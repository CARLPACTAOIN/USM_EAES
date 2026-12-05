@php
    $formId = $year ? 'edit-'.$year->id : 'create';
    $hasFormErrors = old('school_year_form') === $formId && $errors->any();
    $title = $year ? 'Edit '.$year->label : 'New School Year';
    $latestStartYear = collect($schoolYears ?? [])->map(fn ($item) => (int) substr($item->label, 0, 4))->max();
    $suggestedStartYear = $latestStartYear ? $latestStartYear + 1 : (int) now()->format('Y');
    $labelPlaceholder = $suggestedStartYear.'-'.($suggestedStartYear + 1);
@endphp
<dialog id="{{ $formId }}" class="proposal-modal modal-sm" aria-labelledby="{{ $formId }}-title"
        onclick="if (event.target === this) this.close()"
        @if($hasFormErrors) x-data x-init="$nextTick(() => $el.showModal())" @endif>
    <form method="POST" action="{{ $year ? route('dashboard.school-years.workspace.update', $year) : route('dashboard.school-years.workspace.store') }}">
        @csrf
        @if($year)
            @method('PUT')
        @endif
        <input type="hidden" name="school_year_form" value="{{ $formId }}">
        <div class="proposal-modal-header">
            <h2 id="{{ $formId }}-title" class="proposal-modal-title">{{ $title }}</h2>
        </div>
        <div class="proposal-modal-body space-y-4">
            @if($hasFormErrors)
                <ul role="alert" class="list-disc pl-5 text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <div>
                <label for="{{ $formId }}-label" class="form-label">Label</label>
                <input id="{{ $formId }}-label" class="form-input w-full" name="label"
                       value="{{ $hasFormErrors ? old('label') : $year?->label }}"
                       placeholder="{{ $labelPlaceholder }}" pattern="[0-9]{4}-[0-9]{4}" required autofocus>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="{{ $formId }}-start" class="form-label">Starts on</label>
                    <input id="{{ $formId }}-start" class="form-input w-full" type="date" name="starts_on"
                           value="{{ $hasFormErrors ? old('starts_on') : $year?->starts_on->toDateString() }}" required>
                </div>
                <div>
                    <label for="{{ $formId }}-end" class="form-label">Ends on</label>
                    <input id="{{ $formId }}-end" class="form-input w-full" type="date" name="ends_on"
                           value="{{ $hasFormErrors ? old('ends_on') : $year?->ends_on->toDateString() }}" required>
                </div>
            </div>
        </div>
        <div class="proposal-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="btn btn-primary">{{ $year ? 'Save changes' : 'Create draft' }}</button>
        </div>
    </form>
</dialog>
