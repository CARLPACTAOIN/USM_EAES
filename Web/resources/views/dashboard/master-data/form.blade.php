@php
    $formId = 'master-data-'.($record?->id ?? 'create');
    $reopen = $errors->any() && old('form_id') === $formId;
    $fixedParent = $record && $resource === 'programs';
@endphp
<dialog id="{{ $formId }}" class="proposal-modal modal-sm" aria-labelledby="{{ $formId }}-title"
        onclick="if (event.target === this) this.close()" @if($reopen) x-data x-init="$el.showModal()" @endif>
    <form method="POST" action="{{ $record ? route("dashboard.$resource.workspace.update", $record) : route("dashboard.$resource.workspace.store") }}">
        @csrf
        @if($record) @method('PUT') @endif
        <input type="hidden" name="form_id" value="{{ $formId }}">
        <div class="proposal-modal-header">
            <h2 id="{{ $formId }}-title" class="proposal-modal-title">{{ $record ? 'Edit' : 'New' }} {{ $label }}</h2>
        </div>
        <div class="proposal-modal-body space-y-4">
            @if($reopen)
                <div class="form-error" role="alert">
                    @foreach($errors->all() as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @endif
            <div>
                <label for="{{ $formId }}-parent" class="form-label">{{ $parentLabel }}</label>
                @if($fixedParent)
                    <input type="hidden" name="{{ $parentKey }}" value="{{ $record->$parentKey }}">
                    <input id="{{ $formId }}-parent" class="form-input" value="{{ $record->$parentRelation?->name }}" readonly>
                @else
                    <select id="{{ $formId }}-parent" name="{{ $parentKey }}" class="form-input form-select" required>
                        <option value="">Select {{ strtolower($parentLabel) }}</option>
                        @foreach($parents as $parent)
                            <option value="{{ $parent->id }}" @selected(($reopen ? old($parentKey) : $record?->$parentKey) === $parent->id)>
                                {{ $parent->name }} @if($resource === 'programs') ({{ $parent->college?->code }}) @endif
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div>
                <label for="{{ $formId }}-name" class="form-label">Name</label>
                <input id="{{ $formId }}-name" name="name" value="{{ $reopen ? old('name') : $record?->name }}" class="form-input" maxlength="255" required>
            </div>
            <div>
                <label for="{{ $formId }}-code" class="form-label">Code</label>
                <input id="{{ $formId }}-code" name="code" value="{{ $reopen ? old('code') : $record?->code }}" class="form-input" maxlength="20" required>
            </div>
            <div>
                <label for="{{ $formId }}-status" class="form-label">Status</label>
                <select id="{{ $formId }}-status" name="status" class="form-input form-select" required>
                    @foreach(['active' => 'Active', 'inactive' => 'Inactive'] as $status => $title)
                        <option value="{{ $status }}" @selected(($reopen ? old('status') : ($record?->status ?? 'active')) === $status)>{{ $title }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="proposal-modal-footer">
            <div class="proposal-footer-actions">
                <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">{{ $record ? 'Save changes' : 'Create '.$label }}</button>
            </div>
        </div>
    </form>
</dialog>
