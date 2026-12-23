<x-layouts.app :title="($event->title ?: 'Internal event').' — Eventia'">
    <x-page-header :title="$event->title ?: 'Untitled internal event'" description="Internal · Members only">
        <x-slot:actions>
            @if($event->status === 'draft')
                <a class="btn btn-primary" href="{{ route('dashboard.internal-events.edit', $event) }}">Continue draft</a>
            @else
                @if($event->status === 'approved')
                    <a class="btn btn-secondary" href="{{ route('dashboard.internal-events.edit', $event) }}">Edit details</a>
                @endif
                <a class="btn btn-primary" href="{{ route('dashboard.events.analytics', $event) }}">Event analytics</a>
            @endif
        </x-slot:actions>
    </x-page-header>
    <div class="space-y-4">
        <section class="card space-y-3 p-5">
            <h2 class="font-semibold">Schedule</h2>
            <p>{{ $event->venue?->label() ?: $event->location_details }}</p>
            @foreach($event->eventDays->sortBy('date') as $day)
                @foreach($day->sessions as $session)
                    <p>{{ $day->date->format('M j, Y') }} · {{ \Illuminate\Support\Carbon::parse($session->start_time)->format('g:i A') }} – {{ \Illuminate\Support\Carbon::parse($session->end_time)->format('g:i A') }}</p>
                @endforeach
            @endforeach
        </section>
        @if($event->status !== 'draft')
            <section id="attendance" class="card space-y-4 p-5">
                <h2 class="font-semibold">Attendance rules</h2>
                <livewire:dashboard.event-attendance-rules :event-id="$event->id" :is-participating-workspace="false" />
                @if($actions['canUseScanners'] ?? false)
                    <h3 class="font-semibold">Scanner assignments</h3>
                    <livewire:dashboard.event-scanner-access :event-id="$event->id" :is-participating-workspace="false" />
                @endif
            </section>
            <section id="results" class="card space-y-3 p-5">
                <h2 class="font-semibold">Attendance reports</h2>
                <div class="flex flex-wrap gap-3">
                @if($canCorrectAttendance)
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.attendance-corrections', $event) }}">Correct attendance</a>
                @endif
                <a class="btn btn-secondary" href="{{ route('dashboard.events.exports.attendance.pdf', $event) }}">Attendance PDF</a>
                <a class="btn btn-secondary" href="{{ route('dashboard.events.exports.attendance.excel', $event) }}">Attendance Excel</a>
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
