@php($canCopy = auth()->user()?->can('create-proposals')
    && app(\App\Services\AdminScopeService::class)->forUser(auth()->user())?->organizationId === $event->organization_id
    && ! $event->isFromClosedSchoolYear())
<x-proposal-notice tone="warning" title="This event was cancelled">
    <p>{{ $event->cancellation_reason }}</p>
    <p>Cancelled by {{ $event->canceller?->name ?? 'a former account' }} on {{ $event->cancelled_at?->format('M j, Y, g:i A') }}.</p>
    @if($canCopy)
        <form method="POST" action="{{ route('dashboard.proposal-drafts.copy', $event) }}">
            @csrf
            <p>Postponed? Copy the proposal to a new draft, then set the new dates and venue.</p>
            <button type="submit" class="btn btn-secondary">Copy to a new draft</button>
        </form>
    @endif
</x-proposal-notice>
