    <section class="section">
        <h2>Approval metadata</h2>
        @forelse($approvals as $metadata)
            <div class="metadata-block">
                <strong>{{ $metadata['step_title'] ?? 'Approval task' }}</strong>
                <p>{{ str($metadata['decision'] ?? 'approved')->replace('_', ' ')->title() }} by {{ $metadata['actor_name'] ?? 'Recorded approver' }}</p>
                <p>Reference: {{ $metadata['reference_id'] ?? 'N/A' }}</p>
                @if(! blank($metadata['remarks'] ?? null))
                    <p>Remarks: {{ $metadata['remarks'] }}</p>
                @endif
            </div>
        @empty
            <p>No workflow approval metadata was captured for this permit version.</p>
        @endforelse
    </section>

