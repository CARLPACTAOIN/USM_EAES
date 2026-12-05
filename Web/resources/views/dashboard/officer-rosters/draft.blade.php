<dialog id="prepare-roster" class="proposal-modal modal-sm" aria-labelledby="prepare-roster-title"
        x-data @if($errors->any() && old('_dialog') === 'prepare-roster') x-init="$el.showModal()" @endif
        onclick="if (event.target === this) this.close()">
    <form method="POST" enctype="multipart/form-data" action="{{ route('dashboard.officer-rosters.draft', [$organization, $schoolYear]) }}">
        @csrf
        <input type="hidden" name="_roster_workspace" value="1">
        <input type="hidden" name="_dialog" value="prepare-roster">
        <div class="proposal-modal-header">
            <h2 id="prepare-roster-title" class="proposal-modal-title">{{ $roster ? 'Edit draft' : 'Prepare roster' }}</h2>
        </div>
        <div class="proposal-modal-body space-y-4">
            @foreach(['president', 'secretary'] as $index => $position)
                <div>
                    <label class="form-label" for="roster-{{ $position }}">{{ ucfirst($position) }}</label>
                    <input type="hidden" name="officers[{{ $index }}][position_key]" value="{{ $position }}">
                    <select id="roster-{{ $position }}" class="form-input w-full" name="officers[{{ $index }}][user_id]">
                        <option value="">Select a registered member</option>
                        @foreach($members as $member)
                            <option value="{{ $member->id }}" @selected(old("officers.$index.user_id", $activeOfficers->firstWhere('position_key', $position)?->user_id) === $member->id)>
                                {{ $member->name }} · {{ $member->email }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div>
                <label class="form-label" for="roster-adviser">Designated Adviser</label>
                <input id="roster-adviser" class="form-input w-full" value="{{ $adviser->name }}" readonly>
                <input type="hidden" name="officers[2][position_key]" value="adviser">
                <input type="hidden" name="officers[2][user_id]" value="{{ $adviser->id }}">
            </div>
            @foreach($activeOfficers->whereNotIn('position_key', ['president', 'secretary', 'adviser'])->values() as $index => $officer)
                <input type="hidden" name="officers[{{ $index + 3 }}][position_key]" value="{{ $officer->position_key }}">
                <input type="hidden" name="officers[{{ $index + 3 }}][position_title]" value="{{ $officer->position_title }}">
                <input type="hidden" name="officers[{{ $index + 3 }}][user_id]" value="{{ $officer->user_id }}">
            @endforeach
            <div>
                <label class="form-label" for="roster-file">Evidence file</label>
                <input id="roster-file" name="evidence_file" class="form-input w-full" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
            </div>
            <div>
                <label class="form-label" for="attestation-text">Attestation</label>
                <textarea id="attestation-text" name="attestation_text" class="form-input w-full" rows="3" maxlength="5000">{{ old('attestation_text', $roster?->attestation_text) }}</textarea>
                <p class="admin-access-muted-line">Provide evidence or an attestation before submitting.</p>
            </div>
        </div>
        <div class="proposal-modal-footer flex-wrap">
            <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="btn btn-secondary">Save draft</button>
            <button type="submit" class="btn btn-primary" formaction="{{ route('dashboard.officer-rosters.submit', [$organization, $schoolYear]) }}">Submit roster</button>
        </div>
    </form>
</dialog>
