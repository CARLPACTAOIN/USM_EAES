@php
    $formatTime = static fn ($time) => $time ? \Carbon\Carbon::parse((string) $time)->format('g:i A') : null;
    $eventSchedule = static function ($event) use ($formatTime): string {
        $days = $event->eventDays->sortBy('day_number')->values();

        if ($days->isEmpty()) {
            return $event->start_date->format('M d, Y')
                . ($event->end_date && $event->end_date->ne($event->start_date) ? ' - ' . $event->end_date->format('M d, Y') : '');
        }

        $firstDay = $days->first();
        $lastDay = $days->last();
        $timeRange = collect([$formatTime($firstDay->start_time), $formatTime($firstDay->end_time)])->filter()->implode(' - ');

        return $days->count() === 1
            ? trim($firstDay->date->format('M d, Y') . ($timeRange ? " - {$timeRange}" : ''))
            : $firstDay->date->format('M d') . ' - ' . $lastDay->date->format('M d, Y') . ' - ' . $days->count() . ' days';
    };

    $pendingCount = $pendingEvalEvents->count();
    $submittedCount = $submittedEvaluations->count();
    $missedCount = $missedEvalEvents->count();
@endphp

<x-layouts.app :title="'My evaluations — Eventia'">
    <x-page-header title="My evaluations" description="Optional event evaluations appear here after your attendance is recorded. Submit feedback before the deadline." />

    <section aria-labelledby="pending-evaluations">
        <div class="section-head">
            <h2 id="pending-evaluations">Pending evaluations</h2>
            <p>{{ $pendingCount }} pending</p>
        </div>
        @forelse($pendingEvalEvents as $event)
            @php($closesAt = \App\Support\EvaluationWindow::closesAt($event))
            <a href="{{ route('portal.evaluation', $event) }}" class="task-card">
                <span class="record-main">
                    <strong>{{ $event->title }}</strong>
                    <span>{{ $eventSchedule($event) }}</span>
                </span>
                <span class="task-card-due">
                    <span>Closes</span>
                    <strong>{{ $closesAt?->format('M d, Y g:i A') ?? 'when the event window is available' }}</strong>
                </span>
                <span class="btn btn-primary">Evaluate now</span>
            </a>
        @empty
            <div class="record-list"><div class="record-empty"><strong>No evaluations to complete</strong>When you attend an approved event and its evaluation window opens, it will appear here.</div></div>
        @endforelse
    </section>

    <section aria-labelledby="submitted-evaluations">
        <div class="section-head">
            <h2 id="submitted-evaluations">Submitted evaluations</h2>
            <p>{{ $submittedCount }} submitted</p>
        </div>
        <ul class="record-list" role="list">
            @forelse($submittedEvaluations as $evaluation)
                <li><div class="record">
                    <span class="record-main">
                        <strong>{{ $evaluation->event?->title ?? 'Unknown event' }}</strong>
                        <span>{{ $evaluation->event ? $eventSchedule($evaluation->event) : 'Event record unavailable' }}</span>
                    </span>
                    <span class="record-note">Submitted {{ $evaluation->submitted_at?->format('M d, Y g:i A') ?? 'recently' }}</span>
                </div></li>
            @empty
                <li><div class="record-empty"><strong>No submitted evaluations yet</strong>Completed event evaluations will appear here for your reference.</div></li>
            @endforelse
        </ul>
    </section>

    @if($missedCount > 0)
        <details class="disclosure">
            <summary>Closed evaluation windows <span>{{ $missedCount }} closed</span></summary>
            <ul class="record-list" role="list">
                @foreach($missedEvalEvents as $event)
                    @php($closesAt = \App\Support\EvaluationWindow::closesAt($event))
                    <li><div class="record">
                        <span class="record-main">
                            <strong>{{ $event->title }}</strong>
                            <span>{{ $eventSchedule($event) }}</span>
                        </span>
                        <span class="record-note">Closed {{ $closesAt?->format('M d, Y g:i A') ?? 'after the evaluation window' }}</span>
                    </div></li>
                @endforeach
            </ul>
        </details>
    @endif
</x-layouts.app>
