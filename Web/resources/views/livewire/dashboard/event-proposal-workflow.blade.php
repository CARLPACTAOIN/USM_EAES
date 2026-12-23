<div class="proposal-stage">
    @if($errorNotice)
        <x-proposal-notice tone="error">{{ $errorNotice }}</x-proposal-notice>
    @endif

    @if($isParticipatingWorkspace)
        @include('livewire.dashboard.proposal-workflow.invitation')
    @elseif($submission)
        @include('livewire.dashboard.proposal-workflow.submission')
    @elseif($notice && $event->status === \App\Models\Event::STATUS_SUBMITTED)
        @include('livewire.dashboard.proposal-workflow.submitted')
    @else
        @if($event->isCancelled())
            @include('dashboard.events.partials.cancelled-notice')
        @endif
        @if($event->pending_venue_amendment_reason)
            @php($previousPermit = $event->permitVersions->first())
            <x-proposal-notice tone="warning" title="Venue change in progress">
                <p>{{ $event->pending_venue_amendment_reason }}</p>
                <dl class="facts">
                    <div><dt>Approved venue</dt><dd>{{ collect([$previousPermit?->venue_name_snapshot, $previousPermit?->venue_location_snapshot])->filter()->implode(', ') ?: 'Not recorded' }}</dd></div>
                    <div><dt>Proposed venue</dt><dd>{{ $event->venue?->displayName() ?? $event->location_details ?? 'Not chosen yet' }}</dd></div>
                </dl>
                <p>Scanning stays locked until OSA approves the replacement permit.</p>
                @if($canUndoAmendment)
                    <p>You can still keep the approved venue. The proposed change is dropped, the approved permit is reissued, and scanners can start new sessions.</p>
                    <button type="button" class="btn btn-secondary" wire:click="undoVenueAmendment" wire:loading.attr="disabled" wire:target="undoVenueAmendment">
                        <span wire:loading.remove wire:target="undoVenueAmendment">Cancel change and keep approved venue</span>
                        <span wire:loading wire:target="undoVenueAmendment" role="status">Restoring…</span>
                    </button>
                @endif
            </x-proposal-notice>
        @endif

        @if(! $event->workflowRun && ! $event->isCancelled())
            <x-proposal-notice :title="'Proposal '.str($event->status)->replace('_', ' ')">No step-by-step review record is available for this proposal.</x-proposal-notice>
        @endif

        @if($event->permit_version > 0 || $event->venue_confirmation_document_path || in_array($event->status, ['approved', 'completed'], true))
            <nav class="proposal-links" aria-label="Event records">
                @if($event->permit_version > 0)<a class="text-link" href="{{ route('dashboard.events.permit-history', $event) }}">Permit history (version {{ $event->permit_version }})</a>@endif
                @if($event->venue_confirmation_document_path)<a class="text-link" href="{{ route('dashboard.events.venue-evidence', $event) }}">Venue confirmation file</a>@endif
                @if(in_array($event->status, ['approved', 'completed'], true))<a class="text-link" href="{{ route('dashboard.events.analytics', $event) }}" wire:navigate>Event analytics</a>@endif
            </nav>
        @endif

        @if($canAmendVenue)
            <details id="change-approved-venue" class="proposal-disclosure" wire:ignore.self
                     x-data x-init="if (window.location.hash === '#change-approved-venue') $el.open = true">
                <summary>Change the approved venue</summary>
                <form wire:submit="startVenueAmendment">
                    <p>This replaces your current permit. Scanning locks and active scanner sessions end now, then the proposal returns to you so you can choose a new venue. Scanning unlocks after OSA approves the new permit.</p>
                    <label for="venue-amendment-reason-{{ $event->id }}" class="form-label">Why must the venue change?</label>
                    <textarea id="venue-amendment-reason-{{ $event->id }}" rows="3" maxlength="1000" wire:model="amendmentReason"
                              class="form-input @error('amendmentReason') form-input-error @enderror"
                              @error('amendmentReason') aria-invalid="true" aria-describedby="venue-amendment-error-{{ $event->id }}" @enderror></textarea>
                    @error('amendmentReason') <span id="venue-amendment-error-{{ $event->id }}" class="form-error" role="alert">{{ $message }}</span> @enderror
                    <button type="submit" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="startVenueAmendment">
                        <span wire:loading.remove wire:target="startVenueAmendment">Start venue change</span>
                        <span wire:loading wire:target="startVenueAmendment">Starting…</span>
                    </button>
                </form>
            </details>
        @endif
        @if($canCancel)
            <details id="cancel-event" class="proposal-disclosure" wire:ignore.self
                     x-data x-init="if (window.location.hash === '#cancel-event') $el.open = true">
                <summary>Cancel this event</summary>
                <form wire:submit="cancelEvent">
                    <p>This cannot be undone. The review stops, any permit is no longer valid, the venue is released, and scanning ends. The organizer, OSA, reviewers, invited organizations, and scanners are told why. If the event is only postponed, cancel it here and then copy it to a new draft with new dates.</p>
                    <label for="cancellation-reason-{{ $event->id }}" class="form-label">Why is the event cancelled?</label>
                    <textarea id="cancellation-reason-{{ $event->id }}" rows="3" maxlength="1000" wire:model="cancellationReason"
                              class="form-input @error('cancellationReason') form-input-error @enderror"
                              @error('cancellationReason') aria-invalid="true" aria-describedby="cancellation-error-{{ $event->id }}" @enderror></textarea>
                    @error('cancellationReason') <span id="cancellation-error-{{ $event->id }}" class="form-error" role="alert">{{ $message }}</span> @enderror
                    <button type="submit" class="btn btn-destructive" wire:loading.attr="disabled" wire:target="cancelEvent">
                        <span wire:loading.remove wire:target="cancelEvent">Cancel event</span>
                        <span wire:loading wire:target="cancelEvent" role="status">Cancelling…</span>
                    </button>
                </form>
            </details>
        @endif
    @endif
</div>
