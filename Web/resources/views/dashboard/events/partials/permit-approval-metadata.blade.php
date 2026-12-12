@php
    // Latest decision per step; steps the route skipped are listed in one line (F-038).
    $byStep = collect($approvals)
        ->sortBy(fn ($row) => $row['decided_at'] ?? '')
        ->keyBy(fn ($row) => $row['step_key'] ?? ($row['step_title'] ?? uniqid()));
    [$skipped, $decided] = $byStep->partition(fn ($row) => ($row['decision'] ?? null) === 'not_required');
@endphp
<section class="section">
    <h2>Approvals</h2>
    @if($decided->isEmpty())
        <p class="note">No approval decisions were captured for this permit version.</p>
    @else
        <table class="list">
            <tr><th>Step</th><th>Decision</th><th>Decided by</th><th>Date</th><th>Ref.</th></tr>
            @foreach($decided as $row)
                <tr>
                    <td>
                        {{ $row['step_title'] ?? 'Approval step' }}
                        @if(! blank($row['remarks'] ?? null))
                            <p class="remark">{{ $row['remarks'] }}</p>
                        @endif
                    </td>
                    <td>{{ str($row['decision'] ?? 'approved')->replace('_', ' ')->ucfirst() }}</td>
                    <td>{{ $row['actor_name'] ?? 'Recorded approver' }}</td>
                    <td>{{ filled($row['decided_at'] ?? null) ? \Illuminate\Support\Carbon::parse($row['decided_at'])->setTimezone(config('app.timezone'))->format('M j, Y') : '' }}</td>
                    <td class="ref">{{ \Illuminate\Support\Str::afterLast($row['reference_id'] ?? '', '-') }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    @if($skipped->isNotEmpty())
        <p class="note">Not required for this activity: {{ $skipped->pluck('step_title')->filter()->implode(', ') }}.</p>
    @endif
</section>
