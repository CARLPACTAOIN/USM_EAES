@php
    $formId = $editing ? 'master-data-edit' : 'master-data-create';
    $reopen = $editing ? (bool) $failedEditRecord : $errors->any() && old('form_id') === $formId;
    $fixedParent = $editing && $resource === 'programs';
    $form = $editing
        ? ['action' => $initialEdit['action'] ?? null, 'method' => 'PUT', 'x-bind:action' => 'edit.action']
        : ['action' => route("dashboard.$resource.workspace.store")];
    $values = $editing ? $initialEdit : ($reopen ? [
        'parent' => old($parentKey),
        'name' => old('name'),
        'code' => old('code'),
        'status' => old('status'),
    ] : ['status' => 'active']);
@endphp
<x-modal :id="$formId"
         :title="($editing ? 'Edit ' : 'New ').strtolower($label)"
         :open-on-load="$reopen"
         :form="$form">
    @if($editing)
        <x-slot:subtitle><span x-text="edit.subject">{{ $values['subject'] ?? '' }}</span></x-slot:subtitle>
    @endif
    @if($editing)
        <x-error-summary :id="'error-summary-'.$formId" :when="$reopen" x-bind:hidden="!showEditErrors" x-bind:autofocus="showEditErrors" />
    @else
        <x-error-summary :id="'error-summary-'.$formId" :when="$reopen" />
    @endif
    <input type="hidden" name="form_id" value="{{ $editing ? ($values['formId'] ?? '') : $formId }}"
           @if($editing) x-bind:value="edit.formId" @endif>
    <div>
        <label for="{{ $formId }}-parent" class="form-label">{{ $parentLabel }}</label>
        @if($fixedParent)
            <input type="hidden" name="{{ $parentKey }}" value="{{ $values['parent'] ?? '' }}" x-bind:value="edit.parent">
            <input id="{{ $formId }}-parent" class="form-input" value="{{ $values['parentName'] ?? '' }}" x-bind:value="edit.parentName" readonly>
        @else
            <select id="{{ $formId }}-parent" name="{{ $parentKey }}" class="form-input form-select" required data-searchable
                    @if($editing) x-model="edit.parent" x-ref="editParent" @endif>
                <option value="">Select {{ strtolower($parentLabel) }}</option>
                @php($selectedParent = $values['parent'] ?? null)
                @if($resource === 'programs')
                    {{-- Departments grouped by college (UX-STANDARDS §4). --}}
                    @foreach($parents->groupBy(fn ($parent) => $parent->college?->name ?? 'No college')->sortKeys() as $collegeName => $collegeParents)
                        <optgroup label="{{ $collegeName }}">
                            @foreach($collegeParents as $parent)
                                <option value="{{ $parent->id }}" @selected($selectedParent === $parent->id)>{{ $parent->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                @else
                    @foreach($parents as $parent)
                        <option value="{{ $parent->id }}" @selected($selectedParent === $parent->id)>{{ $parent->name }}</option>
                    @endforeach
                @endif
            </select>
        @endif
    </div>
    <div>
        <label for="{{ $formId }}-name" class="form-label">Name</label>
        <input id="{{ $formId }}-name" name="name" value="{{ $values['name'] ?? '' }}" class="form-input" maxlength="255" required
               @if($editing) x-model="edit.name" @endif>
    </div>
    <div>
        <label for="{{ $formId }}-code" class="form-label">Code</label>
        <input id="{{ $formId }}-code" name="code" value="{{ $values['code'] ?? '' }}" class="form-input" maxlength="20" required
               @if($editing) x-model="edit.code" @endif>
    </div>
    <div>
        <label for="{{ $formId }}-status" class="form-label">Status</label>
        <select id="{{ $formId }}-status" name="status" class="form-input form-select" required @if($editing) x-model="edit.status" @endif>
            @foreach(['active' => 'Active', 'inactive' => 'Inactive'] as $status => $title)
                <option value="{{ $status }}" @selected(($values['status'] ?? null) === $status)>{{ $title }}</option>
            @endforeach
        </select>
    </div>
    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create '.strtolower($label) }}</button>
    </x-slot:footer>
</x-modal>
