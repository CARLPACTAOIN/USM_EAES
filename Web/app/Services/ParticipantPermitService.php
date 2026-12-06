<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\ParticipantPermitVersion;
use App\Models\ProposalWorkflowRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ParticipantPermitService
{
    public function issue(EventParticipationScope $scope, ProposalWorkflowRun $run, ?User $actor): ?ParticipantPermitVersion
    {
        return DB::transaction(function () use ($scope, $run, $actor): ?ParticipantPermitVersion {
            $event = Event::query()->lockForUpdate()->findOrFail($scope->event_id);
            $scope = EventParticipationScope::query()->lockForUpdate()->findOrFail($scope->id);

            if (! $scope->isParticipant() || $scope->ppa_status !== EventParticipationScope::PPA_APPROVED
                || $run->event_id !== $event->id || $run->event_participation_scope_id !== $scope->id
                || $run->status !== ProposalWorkflowRun::STATUS_APPROVED || $scope->reviewed_by !== $actor?->id
                || ! $scope->approved_at) {
                return null;
            }

            $parent = $event->currentPermitVersion()->first();
            if (! $parent) {
                return null;
            }

            $latest = $scope->permitVersions()->first();
            if ($latest && $latest->parent_permit_version_id === $parent->id) {
                return $latest;
            }

            if ($latest && ! $latest->superseded_at) {
                $latest->update(['superseded_at' => now()]);
            }

            $packet = $scope->canonicalPpaPacket;
            $snapshot = $latest?->participant_snapshot ?? [
                'organization_id' => $scope->organization_id,
                'organization_name' => $scope->displayName(),
                'delegate_count' => $packet?->delegate_count,
                'budget_cost' => $packet?->budget_cost,
                'budget_breakdown' => $packet?->budget_breakdown,
                'proponent_name' => $packet?->proponent_name,
                'proponent_position' => $packet?->proponent_position,
                'approver_name' => $actor?->name,
                'approvals' => $run->approvalMetadataSnapshot(),
            ];

            return $scope->permitVersions()->create([
                'parent_permit_version_id' => $parent->id,
                'workflow_run_id' => $run->id,
                'version_number' => ($latest?->version_number ?? 0) + 1,
                'verification_reference' => 'PP-'.Str::uuid(),
                'participant_snapshot' => $snapshot,
                'approved_by' => $actor?->id,
                'approved_at' => $scope->approved_at,
                'amendment_reason' => $parent->amendment_reason,
            ]);
        });
    }

    public function issueForEvent(Event $event): void
    {
        $this->approvedScopes()->where('event_id', $event->id)->eachById(fn ($scope) => $this->issueApprovedScope($scope));
    }

    public function approvedScopes(): Builder
    {
        return EventParticipationScope::query()
            ->where('participation_role', EventParticipationScope::ROLE_PARTICIPANT)
            ->where('ppa_status', EventParticipationScope::PPA_APPROVED)
            ->whereNotNull('approved_at')
            ->whereHas('workflowRun', fn ($run) => $run->where('status', ProposalWorkflowRun::STATUS_APPROVED))
            ->with(['reviewedBy', 'workflowRun']);
    }

    public function issueApprovedScope(EventParticipationScope $scope): ?ParticipantPermitVersion
    {
        return $this->issue($scope, $scope->workflowRun, $scope->reviewedBy);
    }

    public function supersedeForEvent(Event $event): void
    {
        ParticipantPermitVersion::query()
            ->whereNull('superseded_at')
            ->whereHas('parentPermitVersion', fn ($parent) => $parent->where('event_id', $event->id))
            ->update(['superseded_at' => now()]);
    }
}
