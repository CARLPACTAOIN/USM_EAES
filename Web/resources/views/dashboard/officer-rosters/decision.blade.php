<dialog id="{{ $dialogId }}" class="proposal-modal modal-sm" aria-labelledby="{{ $dialogId }}-title"
        x-data @if($errors->any() && old('_dialog') === $dialogId) x-init="$el.showModal()" @endif
        onclick="if (event.target === this) this.close()">
    <form method="POST" action="{{ $approveUrl }}">
        @csrf
        <input type="hidden" name="_roster_workspace" value="1">
        <input type="hidden" name="_dialog" value="{{ $dialogId }}">
        <div class="proposal-modal-header">
            <h2 id="{{ $dialogId }}-title" class="proposal-modal-title">{{ $title }}</h2>
        </div>
        <div class="proposal-modal-body">
            <label class="form-label" for="{{ $dialogId }}-remarks">Remarks</label>
            <textarea id="{{ $dialogId }}-remarks" name="remarks" class="form-input w-full" rows="3" maxlength="2000" aria-describedby="{{ $dialogId }}-help">{{ old('_dialog') === $dialogId ? old('remarks') : '' }}</textarea>
            <p id="{{ $dialogId }}-help" class="admin-access-muted-line">{{ $rejectLabel }} requires remarks.</p>
        </div>
        <div class="proposal-modal-footer flex-wrap">
            <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="btn btn-secondary" formaction="{{ $rejectUrl }}">{{ $rejectLabel }}</button>
            <button type="submit" class="btn btn-primary">{{ $approveLabel }}</button>
        </div>
    </form>
</dialog>
