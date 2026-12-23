<?php

namespace App\Services;

use App\Models\OfficerChangeRequest;
use App\Models\OrganizationOfficerRoster;
use App\Models\PendingStudentLink;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\OfficerRosters\OfficerRosterAuthorization;
use App\Support\EvaluationEligibility;
use App\Support\EvaluationWindow;

/**
 * Counts what the current user must act on for each badged sidebar page.
 *
 * Every rule comes from the page itself. Oversight rows that another person is responsible for
 * stay out of the count: OSA sees every unlinked scan and roster, but the organization's officers
 * and Adviser act on them (PRD Student Verification dead-end case, Feature 1.3).
 */
class SidebarBadgeService
{
    public const HOME = 'home';

    public const EVENTS = 'events';

    public const APPROVALS = 'approvals';

    public const UNLINKED_SCANS = 'unlinked_scans';

    public const ROSTERS = 'rosters';

    public const PROFILE = 'profile';

    public const EVALUATIONS = 'evaluations';

    public const TYPES = [
        self::HOME,
        self::EVENTS,
        self::APPROVALS,
        self::UNLINKED_SCANS,
        self::ROSTERS,
        self::PROFILE,
        self::EVALUATIONS,
    ];

    public function __construct(
        private readonly HomeAttentionService $attention,
        private readonly AdminScopeService $adminScopes,
        private readonly OfficerRosterAuthorization $rosters,
        private readonly StudentProfileService $profiles,
    ) {}

    public function countFor(User $user, string $type): int
    {
        return match ($type) {
            // Home totals the "Waiting for you" list; Events and Approvals are its parts.
            self::HOME => $this->attention->itemsForRequest($user)->count(),
            self::EVENTS => $this->attention->itemsForRequest($user)->whereIn('kind', HomeAttentionService::EVENT_KINDS)->count(),
            self::APPROVALS => $this->attention->itemsForRequest($user)->whereIn('kind', HomeAttentionService::APPROVAL_KINDS)->count(),
            self::UNLINKED_SCANS => $this->unlinkedScans($user),
            self::ROSTERS => $this->rosters($user),
            self::PROFILE => $this->profiles->isComplete($user) && ! $this->profiles->schoolYearAwaitingConfirmation($user) ? 0 : 1,
            self::EVALUATIONS => EvaluationEligibility::unansweredEvents($user)
                ->filter(fn ($event): bool => EvaluationWindow::isOpen($event))
                ->count(),
            default => 0,
        };
    }

    /** Unlinked scans of the officer's own organization. */
    private function unlinkedScans(User $user): int
    {
        $scope = $this->adminScopes->forUser($user);

        if (! $scope?->organizationId) {
            return 0;
        }

        return PendingStudentLink::query()
            ->where('status', 'pending')
            ->where('organization_id', $scope->organizationId)
            ->whereHas('event', fn ($events) => $events->visibleTo($scope))
            ->count();
    }

    /** Rosters and change requests the Adviser must decide, and rosters returned to the outgoing officers. */
    private function rosters(User $user): int
    {
        if ($user->hasEffectiveOsaAuthority()) {
            return 0;
        }

        $years = collect([SchoolYear::active(), SchoolYear::incomingDuringTransition()])->filter();
        $pendingChange = fn ($query) => $query->where('status', OfficerChangeRequest::STATUS_PENDING);

        return $years->sum(fn (SchoolYear $year): int => (int) $year->officerRosters()
            ->whereIn('organization_id', $this->rosters->accessibleOrganizations($user, $year)->select('id'))
            ->where(fn ($query) => $query
                ->whereIn('status', [OrganizationOfficerRoster::STATUS_SUBMITTED, OrganizationOfficerRoster::STATUS_CHANGES_REQUESTED])
                ->orWhere(fn ($verified) => $verified
                    ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)
                    ->whereHas('changeRequests', $pendingChange)))
            ->with(['organization', 'schoolYear'])
            ->withCount(['changeRequests as pending_changes_count' => $pendingChange])
            ->get()
            ->sum(fn (OrganizationOfficerRoster $roster): int => match ($roster->status) {
                OrganizationOfficerRoster::STATUS_SUBMITTED => (int) $this->rosters->canVerifyRoster($user, $roster),
                // The roster page lets officers edit only once an Adviser is designated.
                OrganizationOfficerRoster::STATUS_CHANGES_REQUESTED => (int) ($this->rosters->canPrepareRoster($user, $roster->organization, $year)
                    && $this->rosters->designatedAdviser($roster->organization, $year) !== null),
                default => $this->rosters->canVerifyRoster($user, $roster) ? (int) $roster->pending_changes_count : 0,
            }));
    }
}
