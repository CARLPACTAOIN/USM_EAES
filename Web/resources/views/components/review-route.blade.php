@props(['steps'])
{{-- Ordered reviewers. Each step: title, reviewer, role, not_required, unassigned, and optionally state (done|current). --}}
<ol {{ $attributes->class('route') }} role="list">
    @foreach($steps as $step)
        <li @class(['is-done' => ($step['state'] ?? null) === 'done', 'is-current' => ($step['state'] ?? null) === 'current'])>
            <strong>{{ $step['title'] }}</strong>
            @if($step['approved_on_submission'] ?? false)
                <p>{{ $step['submission_label'] ?? 'Approved on submission' }}</p>
            @elseif($step['not_required'])
                <p>{{ \App\Models\ProposalProcessStep::notRequiredLabel($step['not_required_reason'] ?? null) ?? 'Not needed for this venue' }}</p>
            @elseif($step['unassigned'])
                <p class="route-problem">No eligible {{ $step['role'] }} assigned</p>
            @elseif($step['reviewer'] || $step['role'])
                <p>{{ collect([$step['reviewer'], $step['role']])->filter()->unique()->implode(', ') }}</p>
            @endif
            @if(($step['state'] ?? null) === 'current')<p>Reviewing now</p>@endif
        </li>
    @endforeach
</ol>
