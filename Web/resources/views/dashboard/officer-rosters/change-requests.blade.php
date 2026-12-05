<section class="card admin-access-table-card" aria-labelledby="officer-change-requests">
    <div class="admin-access-section-header flex-wrap">
        <h2 id="officer-change-requests" class="font-semibold">Officer change requests</h2>
        @if($canRequestChange && $activeOfficers->isNotEmpty())
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('create-officer-change').showModal()">New change request</button>
        @endif
    </div>
    <div class="admin-access-record-list">
        @forelse($requests as $change)
            <article class="admin-access-record-row">
                <div class="admin-access-record-main">
                    <h3 class="font-semibold">{{ ucfirst($change->request_type) }} · {{ $change->position_title }}</h3>
                    <span class="admin-access-muted-line">{{ $change->oldOfficer->user->name }}@if($change->newUser) → {{ $change->newUser->name }}@endif</span>
                    <p class="mt-2 break-words">{{ $change->reason }}</p>
                    @if($change->evidence_file_name)
                        <a class="underline" href="{{ route('dashboard.officer-roster-workspace.change-evidence', [$organization, $change]) }}">Download {{ $change->evidence_file_name }}</a>
                    @endif
                </div>
                <div class="min-w-0">
                    <span class="admin-access-type-pill">{{ ucfirst($change->status) }}</span>
                    @if($change->decidedBy)
                        <span class="admin-access-muted-line">{{ $change->decidedBy->name }} · {{ $change->decided_at?->format('M j, Y') }}</span>
                    @endif
                    @if($change->decision_remarks)
                        <p class="mt-2 break-words">{{ $change->decision_remarks }}</p>
                    @endif
                </div>
                @if($canDecide && $roster->isVerified() && $change->status === 'pending')
                    <div class="admin-access-record-actions">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('review-{{ $change->id }}').showModal()">Review request</button>
                    </div>
                    @include('dashboard.officer-rosters.decision', [
                        'dialogId' => 'review-'.$change->id,
                        'title' => 'Review '.strtolower($change->position_title).' change',
                        'approveUrl' => route('dashboard.officer-change-requests.approve', [$organization, $change]),
                        'approveLabel' => 'Approve',
                        'rejectUrl' => route('dashboard.officer-change-requests.reject', [$organization, $change]),
                        'rejectLabel' => 'Reject',
                    ])
                @endif
            </article>
        @empty
            <p class="p-4">No officer change requests for this roster.</p>
        @endforelse
    </div>
</section>

@if($canRequestChange && $activeOfficers->isNotEmpty())
    @php
        $rosterAdviser = $activeOfficers->firstWhere('position_key', 'adviser');
        $replacementAdviser = $adviser?->id !== $rosterAdviser?->user_id ? $adviser : null;
        $editingRequest = old('_dialog') === 'create-officer-change';
    @endphp
    <dialog id="create-officer-change" class="proposal-modal modal-sm" aria-labelledby="create-officer-change-title"
            x-data="{ officerId: @js($editingRequest ? old('old_officer_id', '') : ''), adviserOfficerId: @js($rosterAdviser?->id), requestType: @js($editingRequest ? old('request_type', 'replacement') : 'replacement') }"
            @if($errors->any() && $editingRequest) x-init="$el.showModal()" @endif
            onclick="if (event.target === this) this.close()">
        <form method="POST" enctype="multipart/form-data" action="{{ route('dashboard.officer-change-requests.store', $organization) }}">
            @csrf
            <input type="hidden" name="_roster_workspace" value="1">
            <input type="hidden" name="_dialog" value="create-officer-change">
            <div class="proposal-modal-header">
                <h2 id="create-officer-change-title" class="proposal-modal-title">New officer change request</h2>
            </div>
            <div class="proposal-modal-body space-y-4">
                <div>
                    <label class="form-label" for="old-officer">Current officer</label>
                    <select id="old-officer" name="old_officer_id" class="form-input w-full" x-model="officerId" required>
                        <option value="">Select an officer</option>
                        @foreach($activeOfficers as $officer)
                            <option value="{{ $officer->id }}">{{ $officer->position_title }} · {{ $officer->user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="request-type">Request type</label>
                    <select id="request-type" name="request_type" class="form-input w-full" x-model="requestType" required>
                        @foreach(['replacement', 'resignation', 'revocation', 'correction'] as $type)
                            <option value="{{ $type }}" @selected($editingRequest && old('request_type') === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="officerId !== adviserOfficerId">
                    <label class="form-label" for="new-officer">Successor</label>
                    <select id="new-officer" name="new_user_id" class="form-input w-full" :disabled="officerId === adviserOfficerId">
                        <option value="">No successor</option>
                        @foreach($members->whereNotIn('id', $activeOfficers->pluck('user_id')) as $member)
                            <option value="{{ $member->id }}" @selected($editingRequest && old('new_user_id') === $member->id)>{{ $member->name }} · {{ $member->email }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="officerId === adviserOfficerId" x-cloak>
                    @if($replacementAdviser)
                        <label class="form-label" for="new-adviser">Designated successor</label>
                        <input id="new-adviser" class="form-input w-full" readonly value="{{ $replacementAdviser->name }}">
                        <input type="hidden" name="new_user_id" :disabled="officerId !== adviserOfficerId" value="{{ $replacementAdviser->id }}" disabled>
                    @else
                        <p x-show="requestType !== 'correction'">Ask OSA to designate a successor before requesting a change to the Adviser.</p>
                    @endif
                </div>
                <div x-show="requestType === 'correction'" x-cloak>
                    <label class="form-label" for="corrected-title">Corrected title</label>
                    <input id="corrected-title" name="position_title" class="form-input w-full" maxlength="100"
                           :disabled="requestType !== 'correction'" value="{{ $editingRequest ? old('position_title') : '' }}">
                </div>
                <div>
                    <label class="form-label" for="change-reason">Reason</label>
                    <textarea id="change-reason" name="reason" class="form-input w-full" rows="3" minlength="3" maxlength="3000" required>{{ $editingRequest ? old('reason') : '' }}</textarea>
                </div>
                <div>
                    <label class="form-label" for="change-evidence">Evidence file (optional)</label>
                    <input id="change-evidence" name="evidence_file" class="form-input w-full" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                </div>
            </div>
            <div class="proposal-modal-footer">
                <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit request</button>
            </div>
        </form>
    </dialog>
@endif
