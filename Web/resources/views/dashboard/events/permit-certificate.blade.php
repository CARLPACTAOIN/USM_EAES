<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student activity permit — Eventia</title>
    <style>{!! file_get_contents(public_path('css/permit-certificate.css')) !!}</style>
</head>
<body>
@php
    $proposal = $permitVersion->proposal_snapshot ?? [];
    $packet = $permitVersion->canonical_packet_snapshot ?? [];
    $formatDate = fn ($value) => filled($value) ? \Illuminate\Support\Carbon::parse($value)->setTimezone(config('app.timezone'))->format('M j, Y') : null;
    $dateRange = function ($start, $end) use ($formatDate) {
        [$from, $to] = [$formatDate($start), $formatDate($end)];

        return $from && $to && $from !== $to ? "{$from} to {$to}" : ($from ?? $to ?? 'Not recorded');
    };
    $venue = trim(($permitVersion->venue_name_snapshot ?? '').($permitVersion->venue_location_snapshot ? ', '.$permitVersion->venue_location_snapshot : ''), ', ');
    $organizer = data_get($proposal, 'organization_name_snapshot') ?: data_get($proposal, 'organization_name') ?: ($event ?? null)?->organization_name_snapshot ?: ($event ?? null)?->organization?->name ?: 'Organizing office';
    $schedule = collect(data_get($packet, 'program_activities', []))->filter(fn ($row) => is_array($row));
@endphp

@if(($role ?? null) === 'participant')
    @include('dashboard.events.partials.participant-permit-certificate')
@else
    @include('dashboard.events.partials.permit-certificate-masthead', [
        'reference' => $permitVersion->verification_reference,
        'versionNumber' => $permitVersion->version_number,
        'issuedAt' => $permitVersion->approved_at,
    ])

    <div class="identity">
        <p class="activity">{{ data_get($packet, 'title', $event->title) }}</p>
        <p class="organizer">{{ $organizer }}, {{ str(data_get($packet, 'activity_role', 'organizer'))->replace('-', ' ')->lower() }}</p>
    </div>

    <table class="facts">
        <tr>
            <td><p class="label">Dates</p><p class="value">{{ $dateRange(data_get($packet, 'start_date'), data_get($packet, 'end_date')) }}</p></td>
            <td colspan="2"><p class="label">Venue or platform</p><p class="value">{{ $venue ?: 'Not recorded' }}</p></td>
            <td><p class="label">School year</p><p class="value">{{ data_get($proposal, 'school_year_label') ?: data_get($proposal, 'governance_snapshots.metadata.school_year_label') ?: $event->schoolYear?->label ?: 'Not recorded' }}</p></td>
        </tr>
        <tr>
            <td colspan="2"><p class="label">College</p><p class="value">{{ data_get($proposal, 'college_name_snapshot') ?: data_get($proposal, 'governance_snapshots.college_name_snapshot') ?: $event->college_name_snapshot ?: $event->organization?->college?->name ?: 'Not applicable' }}</p></td>
            <td colspan="2"><p class="label">Department</p><p class="value">{{ data_get($proposal, 'department_name_snapshot') ?: data_get($proposal, 'governance_snapshots.department_name_snapshot') ?: $event->department_name_snapshot ?: 'Not applicable' }}</p></td>
        </tr>
        <tr>
            <td><p class="label">Proponent</p><p class="value">{{ data_get($proposal, 'proponent_name_snapshot') ?: data_get($proposal, 'governance_snapshots.proponent_name_snapshot') ?: $event->proponent_name_snapshot ?: 'Not recorded' }}</p></td>
            <td><p class="label">Submitted by</p><p class="value">{{ data_get($proposal, 'submitted_by_name') ?: 'Not recorded' }}</p></td>
            <td><p class="label">Program</p><p class="value">{{ data_get($proposal, 'program_name_snapshot') ?: data_get($proposal, 'governance_snapshots.program_name_snapshot') ?: $event->program_name_snapshot ?: 'All covered programs' }}</p></td>
            <td><p class="label">Final approver</p><p class="value">{{ $permitVersion->approver?->name ?? data_get($permitVersion->permit_snapshot, 'approved_by.name') ?? 'Office of Student Affairs' }}</p></td>
        </tr>
    </table>

    @if($schedule->isNotEmpty())
        <section class="section">
            <h2>Schedule</h2>
            <table class="list">
                <tr><th>Date</th><th>Time</th><th>Activity</th><th>Person in charge</th></tr>
                @foreach($schedule as $row)
                    <tr>
                        <td>{{ $formatDate($row['date'] ?? null) }}</td>
                        <td>{{ $row['time'] ?? trim(($row['start_time'] ?? '').'–'.($row['end_time'] ?? ''), '–') }}</td>
                        <td>{{ $row['activity'] ?? $row['session_name'] ?? '' }}</td>
                        <td>{{ $row['person_in_charge'] ?? '' }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    @endif

    @include('dashboard.events.partials.permit-approval-metadata', ['approvals' => $permitVersion->approval_metadata_snapshot ?? []])

    @if($permitVersion->copyOwners->isNotEmpty())
        <section class="section">
            <h2>Official copies</h2>
            <table class="list">
                <tr><th>Copy</th><th>Held by</th><th>Role</th></tr>
                @foreach($permitVersion->copyOwners as $owner)
                    <tr><td>{{ $owner->copy_label }}</td><td>{{ $owner->owner_name }}</td><td>{{ $owner->owner_role }}</td></tr>
                @endforeach
            </table>
        </section>
    @endif

    <p class="footer">Issued by Eventia from the approved proposal and its approval trail. A newer permit version replaces this one; Permit history in Eventia shows which version is current.</p>
@endif
</body>
</html>
