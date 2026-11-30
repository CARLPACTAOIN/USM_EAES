<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use DomainException;

/**
 * Read-only view of what stands between a proposal and submission. The submission guard and
 * workflow service stay authoritative: nothing here grants or refuses a submission.
 */
class ProposalSubmissionOverview
{
    private const SECTIONS = [
        'basics' => [1, 'Basics', 'Title, category, and proponent details'],
        'schedule_and_venue' => [2, 'Schedule and venue', 'Dates, venue, and confirmation where needed'],
        'program_and_beneficiaries' => [3, 'Program and beneficiaries', 'Rationale, objectives, activities, and participants'],
        'budget' => [4, 'Budget', 'Funding source, total, and itemized costs'],
    ];

    /** Guard messages written for the data model, restated for the person filling in the form. */
    private const MESSAGES = [
        'canonical_packet' => 'The proposal form has not been started.',
        'activity_role' => 'Your organization\'s role must be organizer or co-organizer. Ask OSA to correct this record.',
        'event_participation_scope_id' => 'This proposal is linked to a participant invitation. Ask OSA to correct this record.',
    ];

    public function __construct(
        private readonly EventProposalSubmissionGuard $guard,
        private readonly ProposalWorkflowService $workflows,
        private readonly AdminScopeService $adminScopes,
    ) {}

    public function isOrganizer(Event $event, ?User $user): bool
    {
        $scope = $user ? $this->adminScopes->forUser($user) : null;

        return $scope
            && $user->can('create-proposals')
            && ! $scope->isSuperAdmin()
            && $scope->organizationId === $event->organization_id;
    }

    /**
     * @return array{
     *     readiness: array<string, mixed>,
     *     sections: list<array{title: string, description: string, checked: bool, issues: list<array{message: string, url: string|null}>}>,
     *     route: list<array{title: string, reviewer: string|null, role: string|null, not_required: bool, unassigned: bool}>,
     *     routeProblems: list<string>,
     *     canSubmit: bool,
     *     canAlertOsa: bool,
     *     isOrganizer: bool,
     *     submitLabel: string,
     *     editUrl: string|null
     * }
     */
    public function for(Event $event, User $user): array
    {
        $readiness = $this->guard->readiness($event);
        $isOrganizer = $this->isOrganizer($event, $user);
        $editUrl = $isOrganizer ? $this->editUrl($event) : null;
        $sections = [];

        if ($readiness['total_checks'] > 0) {
            foreach (self::SECTIONS as $key => [$index, $title, $description]) {
                $sections[] = [
                    'title' => $title,
                    'description' => $description,
                    // With no form on record the guard stops early, so the other sections were not checked.
                    'checked' => $event->canonicalPpaPacket !== null || $key === 'basics',
                    'issues' => array_map(fn (array $issue): array => [
                        'message' => self::MESSAGES[$issue['field']] ?? $issue['message'],
                        'url' => $editUrl && $event->status === Event::STATUS_DRAFT
                            ? $editUrl.'?'.http_build_query(['section' => $index, 'fix' => $issue['field']])
                            : $editUrl,
                    ], $readiness['grouped_issues'][$key]),
                ];
            }
        }

        $route = [];
        $routeProblems = [];
        $venueChosen = $event->location_type !== 'on-campus' || $event->venue_id;

        try {
            foreach ($this->workflows->previewOrganizerRoute($event, $user) as $step) {
                // Before a venue is chosen a custodian cannot resolve yet; that is not an OSA setup fault.
                if ($step['unassigned'] && $step['role_key'] === 'venue_custodian' && ! $venueChosen) {
                    $step = ['unassigned' => false, 'role' => 'Depends on the venue you choose'] + $step;
                }

                if ($step['unassigned']) {
                    $routeProblems[] = "No eligible {$step['role']} is assigned for “{$step['title']}”.";
                }

                $route[] = $step;
            }
        } catch (DomainException) {
            $routeProblems[] = 'The approval process for this kind of proposal is not set up correctly.';
        }

        return [
            'readiness' => $readiness,
            'sections' => $sections,
            'route' => $route,
            'routeProblems' => $routeProblems,
            'canSubmit' => $isOrganizer && $readiness['is_submittable'] && $routeProblems === [],
            // Attempting submission is what tells OSA a reviewer is missing.
            'canAlertOsa' => $isOrganizer && $readiness['is_submittable'] && collect($route)->contains('unassigned', true),
            'isOrganizer' => $isOrganizer,
            'submitLabel' => $this->workflows->submissionNeedsPresident($event, $user) ? 'Submit to President' : 'Submit proposal',
            'editUrl' => $editUrl,
        ];
    }

    private function editUrl(Event $event): string
    {
        return $event->status === Event::STATUS_DRAFT
            ? route('dashboard.proposal-drafts.edit', $event)
            : route('dashboard.events', ['status' => $event->status, 'modal' => 'proposal-edit', 'event' => $event]);
    }
}
