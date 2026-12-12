<x-layouts.app :title="'Activity permit preview · '.$event->title.' — Eventia'">
    <x-breadcrumb :items="[
        \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user()),
        \App\Support\Navigation\Breadcrumbs::event($event, auth()->user()),
        ['label' => 'Permit preview'],
    ]" />
    <div class="dashboard-page-header">
        <div>
            <h1 class="dashboard-page-title">Student activity permit preview</h1>
            <p class="dashboard-page-subtitle">{{ $event->organization?->name ?? 'Organizer unavailable' }}. Generated from the proposal.</p>
        </div>
    </div>

    @if(filled($event->pending_venue_amendment_reason))
        <div class="rounded-lg bg-(--color-warning-light) px-4 py-3 text-sm text-(--color-warning)" role="status">
            Venue change in progress. Permit version v{{ $event->permit_version }} is superseded and no longer valid. A new permit is issued after the new venue is approved.
        </div>
    @elseif($event->permit_version < 1)
        <div class="rounded-lg bg-(--color-warning-light) px-4 py-3 text-sm text-(--color-warning)" role="status">
            Preview only — this is not an issued permit. It becomes an official Digital Permit only after every required gate is complete and OSA gives final approval.
        </div>
    @endif

    <div class="grid gap-4">
        <section class="card p-5">
            <h2 class="text-lg font-semibold">Activity details</h2>
            <div class="proposal-detail-grid mt-4">
                <div class="proposal-detail-item"><span class="proposal-detail-label">Activity role</span><span class="proposal-detail-value">{{ ucwords(str_replace('-', ' ', (string) $packet->activity_role)) }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Location branch</span><span class="proposal-detail-value">{{ ucwords(str_replace('-', ' ', (string) $packet->location_type)) }}</span></div>
                <div class="proposal-detail-item proposal-detail-wide"><span class="proposal-detail-label">Activity title</span><span class="proposal-detail-value">{{ $packet->title }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Inclusive dates</span><span class="proposal-detail-value">{{ $packet->start_date?->toFormattedDateString() }} - {{ $packet->end_date?->toFormattedDateString() }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Venue / platform</span><span class="proposal-detail-value">{{ $packet->location_details }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Proponent</span><span class="proposal-detail-value">{{ $packet->proponent_name }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Submitted by</span><span class="proposal-detail-value">{{ $event->organizerParticipationScope?->submittedBy?->name ?? 'N/A' }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Contact</span><span class="proposal-detail-value">{{ $packet->proponent_email }} @if($packet->proponent_contact_number) / {{ $packet->proponent_contact_number }} @endif</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Implementing office</span><span class="proposal-detail-value">{{ $packet->implementing_office }}</span></div>
            </div>
        </section>

        <section class="card p-5">
            <h2 class="text-lg font-semibold">Permit branch</h2>
            <div class="proposal-detail-grid mt-4">
                @if($event->location_type === 'on-campus')
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Campus venue mode</span><span class="proposal-detail-value">{{ $packet->venue_id ? 'OSA-managed venue' : 'Manual campus venue' }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Venue record</span><span class="proposal-detail-value">{{ $event->venue?->displayName() ?? $packet->location_details }}</span></div>
                @elseif($event->location_type === 'off-campus')
                    <div class="proposal-detail-item proposal-detail-wide"><span class="proposal-detail-label">Off-campus venue address</span><span class="proposal-detail-value">{{ $packet->location_details }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Confirming office</span><span class="proposal-detail-value">{{ $packet->venue_confirmation_office }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Confirmation date</span><span class="proposal-detail-value">{{ $packet->venue_confirmation_date?->toFormattedDateString() }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Reference number</span><span class="proposal-detail-value">{{ $packet->venue_confirmation_reference_number ?: 'N/A' }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Private evidence</span><span class="proposal-detail-value">{{ $packet->venue_confirmation_document_original_name ?: 'Not attached' }}</span></div>
                @else
                    <div class="proposal-detail-item proposal-detail-wide"><span class="proposal-detail-label">Online platform or link</span><span class="proposal-detail-value">{{ $packet->location_details }}</span></div>
                    <div class="proposal-detail-item"><span class="proposal-detail-label">Venue confirmation route</span><span class="proposal-detail-value">Not required for online packets</span></div>
                @endif
            </div>
        </section>

        <section class="card p-5">
            <h2 class="text-lg font-semibold">Schedule</h2>
            <div class="table-responsive mt-4">
                <x-proposal-program-table :activities="$packet->program_activities"
                    :activity-fallback="$packet->title" :person-fallback="$packet->proponent_name" />
            </div>
        </section>

        <section class="card p-5">
            <h2 class="text-lg font-semibold">Supporting document status</h2>
            @php $attachments = $packet->attachmentsForLocation($event->location_type); @endphp
            @if($attachments->isEmpty())
                <p class="mt-4 text-sm text-slate-600">No packet attachments are currently available.</p>
            @else
                <ul class="mt-4 grid gap-2 text-sm">
                    @foreach($attachments as $attachment)
                        <li class="flex items-center justify-between gap-4 rounded border border-slate-200 px-3 py-2">
                            <span>{{ $attachment->original_name }}</span>
                            <span class="font-semibold text-emerald-700">Available</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card p-5">
            <h2 class="text-lg font-semibold">Approval / signatories</h2>
            <div class="proposal-detail-grid mt-4">
                <div class="proposal-detail-item"><span class="proposal-detail-label">Proponent</span><span class="proposal-detail-value">{{ $packet->proponent_name }}</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Approval</span><span class="proposal-detail-value">Head of Organization</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Noted by</span><span class="proposal-detail-value">Adviser</span></div>
                <div class="proposal-detail-item"><span class="proposal-detail-label">Permit version</span><span class="proposal-detail-value">{{ $event->permit_version > 0 ? 'v'.$event->permit_version.(filled($event->pending_venue_amendment_reason) ? ' (superseded)' : '') : 'Pending approval' }}</span></div>
            </div>
        </section>
    </div>
</x-layouts.app>
