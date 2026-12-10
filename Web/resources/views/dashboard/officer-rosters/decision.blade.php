<x-modal :id="$dialogId" :title="$title" :subtitle="$organization->name"
         :open-on-load="$errors->any() && old('_dialog') === $dialogId"
         :form="['action' => $approveUrl]">
    <x-error-summary :id="'error-summary-'.$dialogId" :when="old('_dialog') === $dialogId" />
    <input type="hidden" name="_roster_workspace" value="1">
    <input type="hidden" name="_dialog" value="{{ $dialogId }}">
    <label class="form-label" for="{{ $dialogId }}-remarks">Remarks</label>
    <textarea id="{{ $dialogId }}-remarks" name="remarks" class="form-input w-full" rows="3" maxlength="2000" aria-describedby="{{ $dialogId }}-help">{{ old('_dialog') === $dialogId ? old('remarks') : '' }}</textarea>
    <p id="{{ $dialogId }}-help" class="admin-access-muted-line">{{ $rejectLabel }} requires remarks.</p>
    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-secondary" formaction="{{ $rejectUrl }}">{{ $rejectLabel }}</button>
        <button type="submit" class="btn btn-primary">{{ $approveLabel }}</button>
    </x-slot:footer>
</x-modal>
