{{-- Participant permit body. Uses $proposal, $packet, $dateRange, $venue, $organizer from permit-certificate.blade.php. --}}
@include('dashboard.events.partials.permit-certificate-masthead', [
    'reference' => $participantPermit->verification_reference,
    'versionNumber' => $participantPermit->version_number,
    'issuedAt' => $participantPermit->created_at,
    'underPermit' => $permitVersion->verification_reference,
])

<div class="identity">
    <p class="activity">{{ data_get($packet, 'title') ?: data_get($proposal, 'title') }}</p>
    <p class="organizer">{{ data_get($participantPermit->participant_snapshot, 'organization_name') }}, participant. Organized by {{ $organizer }}.</p>
</div>

<table class="facts">
    <tr>
        <td><p class="label">Dates</p><p class="value">{{ $dateRange(data_get($proposal, 'start_date') ?: data_get($packet, 'start_date'), data_get($proposal, 'end_date') ?: data_get($packet, 'end_date')) }}</p></td>
        <td colspan="2"><p class="label">Venue or platform</p><p class="value">{{ $venue ?: 'Not recorded' }}</p></td>
        <td><p class="label">Delegates</p><p class="value">{{ data_get($participantPermit->participant_snapshot, 'delegate_count') ?? 'Not recorded' }}</p></td>
    </tr>
    <tr>
        <td colspan="2"><p class="label">Proponent</p><p class="value">{{ data_get($participantPermit->participant_snapshot, 'proponent_name') ?: 'Not recorded' }}</p></td>
        <td colspan="2"><p class="label">Final approver</p><p class="value">{{ data_get($participantPermit->participant_snapshot, 'approver_name') ?: 'Office of Student Affairs' }}</p></td>
    </tr>
</table>

@include('dashboard.events.partials.permit-approval-metadata', ['approvals' => data_get($participantPermit->participant_snapshot, 'approvals', [])])

<p class="footer">Issued by Eventia from the approved participant proposal and its approval trail. It is valid together with the organizer's permit named above.</p>
