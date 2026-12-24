<x-layouts.app :title="'Student portal — Eventia'">
    <x-page-header :title="'Welcome, '.$user->name" description="Your event attendance and the feedback you can still give." />

    @if($yearToConfirm && $user->organization_id && $user->student_id_number)
        <section class="callout" aria-labelledby="confirm-organization">
            <div>
                <h2 id="confirm-organization">Confirm your organization for {{ $yearToConfirm->label }}</h2>
                <p>A new School Year has started. Check your year level and organization, then save your profile so scanners can record your attendance.</p>
            </div>
            <a href="{{ route('portal.profile') }}" class="btn">Confirm organization</a>
        </section>
    @elseif(! $profileComplete)
        <section class="callout" aria-labelledby="complete-profile">
            <div>
                <h2 id="complete-profile">Complete your profile</h2>
                <p>Register your college, organization, student ID, and physical QR code to start tracking attendance.</p>
            </div>
            <a href="{{ route('portal.profile') }}" class="btn">Complete profile</a>
        </section>
    @endif

    @if($profileComplete && ! \App\Support\PrivacyNotice::acceptedBy($user))
        <section class="callout" aria-labelledby="privacy-agreement">
            <div>
                <h2 id="privacy-agreement">Review how Eventia uses your data</h2>
                <p>Read the <a class="text-link" href="{{ route('privacy') }}">privacy notice</a>, then confirm that you agree.</p>
            </div>
            <form method="POST" action="{{ route('portal.privacy.accept') }}">
                @csrf
                <button type="submit" class="btn">I have read it and agree</button>
            </form>
        </section>
    @endif

    <section aria-labelledby="pending-evaluations">
        <div class="section-head">
            <h2 id="pending-evaluations">Pending evaluations</h2>
            <a href="{{ route('portal.evaluations') }}" class="text-link">All evaluations</a>
        </div>
        <ul class="record-list" role="list">
            @forelse($pendingEvalEvents as $event)
                <li><a href="{{ route('portal.evaluation', $event->id) }}">
                    <span class="record-date"><b>{{ $event->start_date->format('j') }}</b>{{ $event->start_date->format('M Y') }}</span>
                    <span class="record-main"><strong>{{ $event->title }}</strong><span>Optional feedback</span></span>
                    <span class="text-link">Evaluate</span>
                </a></li>
            @empty
                <li><div class="record-empty"><strong>All caught up!</strong>No pending evaluations at this time.</div></li>
            @endforelse
        </ul>
    </section>

    <section aria-labelledby="recent-attendance">
        <div class="section-head"><h2 id="recent-attendance">Recent attendance</h2></div>
        <ul class="record-list" role="list">
            @foreach($processingScans as $scan)
                <li><div class="record">
                    <span class="record-main">
                        <strong>{{ $scan->event->title }}</strong>
                        <span>{{ $scan->scan_type === 'time_in' ? 'Time-In' : 'Time-Out' }} {{ $scan->scanned_at->format('M d, g:i A') }}</span>
                    </span>
                    <span class="record-badges"><span class="badge badge-pending">Scanned, still processing</span></span>
                </div></li>
            @endforeach
            @forelse($recentAttendance as $record)
                <li><div class="record">
                    <span class="record-main">
                        <strong>{{ $record->event->title ?? 'Unknown event' }}</strong>
                        <span>{{ $record->time_in ? \Carbon\Carbon::parse($record->time_in)->format('M d, g:i A') : 'No time-in' }}</span>
                    </span>
                    @php
                        [$punctualityLabel, $punctualityTone] = match ($record->society_status) {
                            'late', 'late_cutoff' => ['Late', 'badge-pending'],
                            'absent' => ['Absent', 'badge-rejected'],
                            default => ['On time', 'badge-approved'],
                        };
                    @endphp
                    <span class="record-badges">
                        @if($record->is_corrected)<span class="badge badge-pending">Corrected by organizer</span>@endif
                        <span class="badge {{ $record->completion_status === 'complete' ? 'badge-approved' : 'badge-pending' }}">{{ $record->completion_status === 'complete' ? 'Complete' : 'Partial' }}</span>
                        <span class="badge {{ $punctualityTone }}">{{ $punctualityLabel }}</span>
                    </span>
                </div></li>
            @empty
                @if($processingScans->isEmpty())
                    <li><div class="record-empty"><strong>No attendance records</strong>Attend events and scan your QR code to see your history here.</div></li>
                @endif
            @endforelse
        </ul>
    </section>
</x-layouts.app>
