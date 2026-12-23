<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Support\EventReportAccess;

class EventAccessGuard
{
    public const WORKSPACE_ROLES = 'Super Admin (OSA)|USG Admin|LSG Admin|Society Admin|Academic Unit Admin|Office Event Admin|HR Admin|Faculty|Chief Security';

    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly ProposalWorkflowTaskService $proposalWorkflowTasks,
        private readonly ParticipationScopeService $participationScopes,
    ) {}

    public function authorize(Event $event, User $user, bool $refreshTaskEligibility = true): void
    {
        if ($message = $this->denial($event, $user, $refreshTaskEligibility)) {
            abort(403, $message);
        }
    }

    public function canViewParentEvent(Event $event, User $user): bool
    {
        return $this->denial($event, $user, false) === null;
    }

    public function canOpenWorkspace(Event $event, User $user): bool
    {
        if ($event->isFromClosedSchoolYear() && ! $user->hasEffectiveOsaAuthority()) {
            return EventReportAccess::canViewHistory($event, $user);
        }

        return $user->hasAnyRole(explode('|', self::WORKSPACE_ROLES))
            && ($this->canViewParentEvent($event, $user)
                || ($event->status !== Event::STATUS_DRAFT
                    && $this->participationScopes->workspaceParticipantScopes($event, $user)->isNotEmpty()));
    }

    public function workspaceUrl(Event $event, User $user): ?string
    {
        return $this->canOpenWorkspace($event, $user) ? route('dashboard.events.show', $event) : null;
    }

    private function denial(Event $event, User $user, bool $refreshTaskEligibility): ?string
    {
        $scope = $this->adminScopes->forUser($user);

        if ($event->isInternal()) {
            return $scope?->canAccessEvent($event) ? null : 'Organizer access required.';
        }

        if ($scope?->isOrganizationScoped() && ! $scope->matchesEventSchoolYear($event)) {
            return 'Access denied. Restricted to your School Year boundary.';
        }

        if ($this->proposalWorkflowTasks->userCanAccessEventTaskContext($user, $event, $refreshTaskEligibility)) {
            return null;
        }

        if (! $scope) {
            return 'Access denied. No active admin assignment found.';
        }

        if ($scope->isSuperAdmin()) {
            if ($event->status === 'draft') {
                return 'Draft proposals are visible only to their organizers until submitted.';
            }

            return null;
        }

        if ($scope->canAccessEvent($event)) {
            return null;
        }

        return $scope->isLsgAdmin()
            ? 'Access denied. LSG Admin restricted to college boundary.'
            : 'Access denied. Restricted to your organization boundary.';
    }
}
