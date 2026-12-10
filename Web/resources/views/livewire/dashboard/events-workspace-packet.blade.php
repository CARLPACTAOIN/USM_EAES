<div class="ppa-status-grid">
    @if($isParticipatingWorkspace && $primaryParticipantScope)
        <span class="badge badge-{{ str_replace('_', '-', $primaryParticipantScope->ppa_status) }}">
            {{ ucwords(str_replace('_', ' ', $primaryParticipantScope->ppa_status)) }}
        </span>

        <span class="ppa-status-item {{ $primaryParticipantScope->invitation_acknowledged_at ? 'ppa-status-item--ok' : 'ppa-status-item--warn' }}">
            @if($primaryParticipantScope->invitation_acknowledged_at)
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Acknowledged
            @else
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 3h.01M12 3a9 9 0 100 18 9 9 0 000-18z"/></svg>
                Needs acknowledgement
            @endif
        </span>

        <hr class="ppa-status-divider">

        <div class="ppa-status-group">
            <span class="ppa-status-item {{ $primaryParticipantScope->canonicalPpaPacket || $primaryParticipantScope->ppa_softcopy_path ? 'ppa-status-item--ok' : 'ppa-status-item--warn' }}">
                @if($primaryParticipantScope->canonicalPpaPacket || $primaryParticipantScope->ppa_softcopy_path)
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                @else
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01"/></svg>
                @endif
                Packet
            </span>
        </div>

        <span class="ppa-status-item ppa-status-item--muted">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            {{ $approvedScopeCount > 0 ? 'Scanner ready' : 'Scanner locked' }}
        </span>
    @else
        <div class="ppa-status-group">
            @php($venueStatus = $venueStatuses[$event->id])
            <span class="ppa-status-item {{ match ($venueStatus['state']) {
                'ok' => 'ppa-status-item--ok',
                'pending' => 'ppa-status-item--muted',
                default => 'ppa-status-item--warn',
            } }}">
                @if($venueStatus['state'] === 'ok')
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                @elseif($venueStatus['state'] === 'pending')
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v5l3 2"/></svg>
                @else
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01"/></svg>
                @endif
                {{ $venueStatus['label'] }}
            </span>
            @if($event->proposal_document_path && empty($readOnly))
                <a href="{{ route('dashboard.events.proposal-document', $event->id) }}" class="ppa-status-item ppa-status-item--ok hover:underline">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Legacy file
                </a>
            @else
                <span class="ppa-status-item {{ $event->canonicalPpaPacket ? 'ppa-status-item--ok' : 'ppa-status-item--warn' }}">
                    @if($event->canonicalPpaPacket)
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    @else
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01"/></svg>
                    @endif
                    Packet
                </span>
            @endif
        </div>

        <div class="ppa-status-group" style="margin-top: 0.125rem;">
            @if($event->permit_version > 0)<span class="ppa-scope-badge">Permit v{{ $event->permit_version }}</span>@endif
            <span class="ppa-scope-badge">{{ $approvedScopeCount }} scope{{ $approvedScopeCount !== 1 ? 's' : '' }}</span>
            <span class="ppa-scope-badge">{{ $participantScopeCount }} participant{{ $participantScopeCount !== 1 ? 's' : '' }}</span>
        </div>
    @endif
</div>
