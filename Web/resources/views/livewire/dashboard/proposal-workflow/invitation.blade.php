@php
    $acknowledged = $primaryParticipantScope?->invitation_acknowledged_at;
    $ppaOpen = in_array($primaryParticipantScope?->ppa_status, ['draft', 'revision_requested'], true);
@endphp
@if($notice)
    <x-proposal-notice tone="success" :title="$notice">
        @if($ppaOpen) Your participant proposal still needs to be sent. Choose Submit PPA to continue. @endif
    </x-proposal-notice>
@endif
<dl class="facts">
    <div><dt>Organizer</dt><dd>{{ $event->organization?->name ?? 'Not set' }}</dd></div>
    <div><dt>Dates</dt><dd>{{ $event->start_date?->format('M j, Y') ?? 'Not set' }}@if($event->end_date && $event->start_date && $event->end_date->ne($event->start_date)) to {{ $event->end_date->format('M j, Y') }}@endif</dd></div>
    <div><dt>Venue</dt><dd>{{ $event->venue?->displayName() ?? ($event->location_details ?: 'Not set') }}</dd></div>
</dl>
@if(! $user?->hasRole('Super Admin (OSA)') && $primaryParticipantScope && ! $acknowledged)
    <p>Acknowledging tells the organizer you received this invitation. It does not submit your participant proposal.</p>
    <div class="submit-actions submit-actions--end">
        @unless($inlineInvitation)
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog')?.close()">Not now</button>
        @endunless
        <button type="button" class="btn btn-primary" wire:click="acknowledgeParticipantInvitation" wire:loading.attr="disabled" wire:target="acknowledgeParticipantInvitation">
            <span wire:loading.remove wire:target="acknowledgeParticipantInvitation">Acknowledge invitation</span>
            <span wire:loading wire:target="acknowledgeParticipantInvitation">Saving…</span>
        </button>
    </div>
@elseif($acknowledged && ! $notice)
    <p>Acknowledged {{ $acknowledged->format('M j, Y') }}.</p>
@endif
