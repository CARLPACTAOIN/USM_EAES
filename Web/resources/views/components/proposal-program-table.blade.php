@props(['activities', 'activityFallback' => 'N/A', 'personFallback' => 'N/A'])

@php
    $sessions = collect($activities)
        ->filter(fn (mixed $item) => is_array($item))
        ->map(fn (array $item) => $item + [
            'session_start' => $item['start_time'] ?? null,
            'session_end' => $item['end_time'] ?? null,
        ])
        ->sortBy([['date', 'asc'], ['start_time', 'asc']])
        ->groupBy(fn (array $item) => json_encode([
            $item['date'] ?? null,
            $item['session_start'],
            $item['session_end'],
        ]));
@endphp

<table class="data-table">
    <thead><tr><th scope="col">Date</th><th scope="col">Item time</th><th scope="col">Activity</th><th scope="col">Person-in-charge</th></tr></thead>
    @foreach($sessions as $items)
        @php
            $firstItem = $items->first();
            $sessionStart = $firstItem['session_start'];
            $sessionEnd = $firstItem['session_end'];
        @endphp
        <tbody>
            @if(filled($sessionStart) && filled($sessionEnd))
                <tr>
                    <th scope="rowgroup" colspan="4">
                        {{ ($firstItem['session_name'] ?? '') ?: 'Session' }} ({{ $sessionStart }}–{{ $sessionEnd }})
                    </th>
                </tr>
            @endif
            @foreach($items as $item)
                <tr>
                    <td>{{ filled($item['date'] ?? null) ? $item['date'] : '—' }}</td>
                    <td>{{ filled($item['start_time'] ?? null) && filled($item['end_time'] ?? null) ? $item['start_time'].'–'.$item['end_time'] : '—' }}</td>
                    <td>{{ $item['activity'] ?? $activityFallback }}</td>
                    <td>{{ $item['person_in_charge'] ?? $personFallback }}</td>
                </tr>
            @endforeach
        </tbody>
    @endforeach
</table>
