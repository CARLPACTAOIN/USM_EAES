<x-layouts.app :title="$event->title.' — Attendance — Eventia'">
    <style>
        .internal-attendance .analytics-card-header,
        .internal-attendance .analytics-filter-toolbar,
        .internal-attendance .analytics-filter-title {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .5rem;
        }
        .internal-attendance .analytics-card-header { justify-content: space-between; }
        .internal-attendance .analytics-card-body { padding: 1rem; }
        .internal-attendance .analytics-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
            gap: .875rem;
        }
        .internal-attendance .analytics-filter-field { display: grid; gap: .375rem; min-width: 0; }
        .internal-attendance .analytics-filter-label { font-size: .875rem; font-weight: 600; }
        .internal-attendance .analytics-filter-control { min-height: 2.75rem; width: 100%; }
        .internal-attendance .analytics-filter-control--rows { width: auto; }
        .internal-attendance .analytics-filter-search-icon { display: none; }
        .internal-attendance .analytics-table-wrap { overflow-x: auto; }
        .internal-attendance .analytics-table { width: 100%; text-align: left; }
        .internal-attendance :is(th, td) { padding: .875rem; border-bottom: 1px solid var(--color-border); }
    </style>
    <x-page-header :title="$event->title" description="Internal · Attendance analytics">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('dashboard.events.show', $event) }}">Open event</a>
            <a class="btn btn-secondary" href="{{ route('dashboard.events.exports.attendance.pdf', $event) }}">Attendance PDF</a>
            <a class="btn btn-primary" href="{{ route('dashboard.events.exports.attendance.excel', $event) }}">Attendance Excel</a>
        </x-slot:actions>
    </x-page-header>
    <div class="space-y-4">
        <dl class="grid gap-3 sm:grid-cols-3">
            @foreach(['Expected members' => 'expected_audience', 'Attended' => 'attended_expected', 'Attendance rate' => 'attendance_rate'] as $label => $key)
                <div class="card p-5">
                    <dt>{{ $label }}</dt>
                    <dd class="text-2xl font-semibold">{{ $analytics['attendance'][$key] }}{{ $key === 'attendance_rate' ? '%' : '' }}</dd>
                </div>
            @endforeach
        </dl>
        <section class="card space-y-3 p-5">
            <h2 class="font-semibold">Session attendance</h2>
            @foreach($analytics['daily_attendance'] as $day)
                @foreach($day['sessions'] as $session)
                    <p>{{ $day['date'] }} · {{ $session['start_time'] }} – {{ $session['end_time'] }} · {{ $session['attended_expected'] }} of {{ $session['expected_audience'] }} attended · {{ $session['complete'] }} complete</p>
                @endforeach
            @endforeach
        </section>
        <section class="internal-attendance min-w-0">
            <livewire:dashboard.event-analytics-participant-filters :event-id="$event->id" />
        </section>
    </div>
</x-layouts.app>
