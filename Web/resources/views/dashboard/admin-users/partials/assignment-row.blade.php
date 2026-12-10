@php
    $isOsa = $assignment->role_name === \App\Services\AdminAssignmentService::OSA_ROLE;
    $isInstitutional = $assignment->source_type === \App\Models\AdminAssignment::SOURCE_OSA_DESIGNATION;
@endphp

<article class="admin-access-record-row admin-access-assignment-row" wire:key="assignment-row-{{ $assignment->id }}">
    <div class="admin-access-record-main">
        <div class="admin-access-entity">
            <span class="admin-access-entity-mark">{{ str($assignment->user?->name)->substr(0, 1)->upper() }}</span>
            <span class="min-w-0">
                <span class="block font-medium text-(--color-text-primary) truncate">{{ $assignment->user?->name }}</span>
                <span class="block text-xs text-(--color-text-secondary) font-data truncate">{{ $assignment->user?->email }}</span>
            </span>
        </div>
        <div class="admin-access-record-meta">
            <span class="admin-access-meta-text">{{ $assignment->role_name }}</span>
            @if($assignment->is_primary_admin)
                <span class="badge badge-pending">Primary</span>
            @endif
            <span class="badge badge-{{ $assignment->status === 'active' ? 'approved' : ($assignment->status === 'revoked' ? 'rejected' : 'pending') }}">{{ ucfirst($assignment->status) }}</span>
        </div>
    </div>
    <div class="admin-access-record-detail">
        <span class="admin-access-detail-label">Scope</span>
        <span class="break-words">{{ $assignment->organization?->acronym ?? $assignment->department?->name ?? $assignment->college?->code ?? 'University-wide' }}</span>
        <span class="admin-access-detail-separator"></span>
        <span class="admin-access-detail-label">Term</span>
        <span class="font-data">{{ $assignment->schoolYear?->label ?? $assignment->academic_year }}</span>
        @if($assignment->term_start || $assignment->term_end)
            <span class="text-xs text-(--color-text-tertiary)">{{ $assignment->term_start?->format('M d, Y') ?? 'Open' }} - {{ $assignment->term_end?->format('M d, Y') ?? 'Open' }}</span>
        @endif
    </div>
    <div class="admin-access-record-actions">
        @if($assignment->status === \App\Models\AdminAssignment::STATUS_ACTIVE)
            <div class="admin-access-action-row">
                @unless($isOsa || $isInstitutional)
                    <button type="button"
                            wire:click="expireAssignment('{{ $assignment->id }}')"
                            wire:loading.attr="disabled"
                            wire:target="expireAssignment"
                            class="btn btn-secondary btn-sm">Expire</button>
                @endunless
                @if(!$isOsa || in_array($assignment->id, $activeOsaIds, true))
                    <button type="button"
                            wire:click="confirmRevoke('{{ $assignment->id }}')"
                            wire:loading.attr="disabled"
                            wire:target="confirmRevoke('{{ $assignment->id }}')"
                            aria-label="Revoke {{ $assignment->user?->name }}'s {{ $assignment->role_name }} assignment"
                            @disabled($isOsa && count($activeOsaIds) === 1)
                            class="btn btn-destructive btn-sm">Revoke</button>
                @endif
            </div>
        @else
            <span class="text-xs text-(--color-text-secondary)">Closed</span>
        @endif
    </div>
</article>
