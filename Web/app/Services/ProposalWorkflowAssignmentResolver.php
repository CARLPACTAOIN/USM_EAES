<?php

namespace App\Services;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\ProposalProcessStep;
use App\Models\SchoolYear;
use App\Models\User;

class ProposalWorkflowAssignmentResolver
{
    public const REVIEWER_ROLES = [
        'proponent' => 'Proponent',
        'organization_head' => 'Organization Head',
        'adviser' => 'Faculty Adviser',
        'dept_chair' => 'Department Chairperson',
        'college_dean' => 'College Dean',
        'chief_security' => 'Chief of Campus Security',
        'venue_custodian' => 'Venue Custodian',
        'osa' => 'Office of Student Affairs (OSA)',
    ];

    public const FIXED_APPLICABILITY_ROLES = ['organization_head', 'venue_custodian', 'osa'];

    public function __construct(private readonly ProposalGovernanceService $governance) {}

    /**
     * @return array{
     *     assigned_user_id: ?string,
     *     assigned_role: ?string,
     *     assigned_scope: ?string,
     *     metadata: array<string, mixed>
     * }
     */
    public function resolve(
        Event $event,
        ProposalProcessStep $step,
        User $actor,
        ?EventParticipationScope $subject = null,
    ): array {
        $event->loadMissing([
            'schoolYear',
            'organization.department.college',
            'department',
            'venue',
            'proponent',
        ]);
        $subject?->loadMissing([
            'schoolYear',
            'organization.department.college',
            'department',
            'college',
        ]);

        $config = $step->condition_config ?? [];
        $roleKey = $this->normalizeRoleKey($config['assigned_role'] ?? null);
        $scopeKey = $this->normalizeScopeKey($config['assigned_scope'] ?? null);

        if ($roleKey === 'venue_custodian' && ! $step->is_required) {
            throw new WorkflowAssignmentResolutionException(
                'Venue Custodian workflow steps must be required.',
                $roleKey,
                'Venue Custodian',
                $step->step_key,
                $step->title,
            );
        }

        if ($roleKey === null) {
            return [
                'assigned_user_id' => null,
                'assigned_role' => null,
                'assigned_scope' => $scopeKey,
                'metadata' => [
                    'assignment' => [
                        'role_key' => null,
                        'scope_key' => $scopeKey,
                        'scope' => $this->scopeSnapshot($event, $subject),
                        'resolved_at' => now()->toIso8601String(),
                    ],
                ],
            ];
        }

        $resolved = $this->resolveUser($event, $roleKey, $actor, $subject);

        if (! $resolved['user'] && ($step->is_required || $roleKey === 'venue_custodian') && ! $this->allowsMissingRequiredAssignee($step, $roleKey, $config)) {
            $roleLabel = $this->roleLabel($roleKey);

            throw new WorkflowAssignmentResolutionException(
                "{$roleLabel} could not be resolved for workflow step {$step->title}.",
                $roleKey,
                $roleLabel,
                $step->step_key,
                $step->title,
            );
        }

        /** @var User|null $user */
        $user = $resolved['user'];

        return [
            'assigned_user_id' => $user?->id,
            'assigned_role' => $roleKey,
            'assigned_scope' => $scopeKey,
            'metadata' => [
                'assignment' => [
                    'role_key' => $roleKey,
                    'role_label' => $this->roleLabel($roleKey),
                    'scope_key' => $scopeKey,
                    'scope' => $this->scopeSnapshot($event, $subject),
                    'source' => $resolved['source'],
                    'assigned_user_snapshot' => $user ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ] : null,
                    'resolved_at' => now()->toIso8601String(),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function allowsMissingRequiredAssignee(ProposalProcessStep $step, string $roleKey, array $config): bool
    {
        if (in_array($roleKey, ['venue_custodian', 'dept_chair', 'college_dean'], true)) {
            return false;
        }

        if ((bool) data_get($config, 'allow_unassigned_required', false)) {
            return true;
        }

        return $roleKey === 'osa'
            && $step->step_key === 'participant_osa_approval'
            && ! User::role('Super Admin (OSA)')->exists();
    }

    /**
     * @return array{user: ?User, source: array<string, mixed>}
     */
    private function resolveUser(
        Event $event,
        string $roleKey,
        User $actor,
        ?EventParticipationScope $subject,
    ): array {
        $organization = $this->subjectOrganization($event, $subject);
        $schoolYear = $this->subjectSchoolYear($event, $subject);

        return match ($roleKey) {
            'proponent' => $this->fromOfficer($this->governance->resolveProponentOfficer(
                $organization,
                $schoolYear,
                $subject ? $actor : ($event->proponent ?? $actor),
            )),
            'organization_head', 'adviser' => $this->fromOfficer(
                $this->governance->activeOfficers($organization, $schoolYear, $roleKey)->first(),
            ),
            'dept_chair', 'college_dean' => $this->fromInstitutionalAssignment(
                $this->governance->institutionalApprovers(
                    $roleKey,
                    $roleKey === 'dept_chair' ? $this->subjectDepartment($event, $subject)?->id : $this->subjectCollege($event, $subject)?->id,
                    $schoolYear?->id,
                )->with('user')->first(),
            ),
            'chief_security' => $this->resolveInstitutionalAssignment(
                $event,
                ['Chief Security', 'Office of Security', 'Security Admin'],
                $subject,
            ) ?? $this->fromUser(User::role('Chief Security')->first(), 'spatie_role', 'Chief Security'),
            'osa' => $this->resolveInstitutionalAssignment(
                $event,
                ['Super Admin (OSA)'],
                $subject,
            ) ?? $this->fromUser(User::role('Super Admin (OSA)')->first(), 'spatie_role', 'Super Admin (OSA)'),
            'venue_admin' => $this->resolveInstitutionalAssignment(
                $event,
                ['Venue Custodian', 'Venue Admin', 'Campus Facilities Office'],
                $subject,
            ),
            'venue_custodian' => $this->resolveVenueCustodian($event),
            default => $this->resolveInstitutionalAssignment($event, [$this->roleLabel($roleKey)], $subject),
        };
    }

    /** @return array{user: ?User, source: array<string, mixed>} */
    private function resolveVenueCustodian(Event $event): array
    {
        $assignment = $event->venue?->custodianAssignments()
            ->with('user')
            ->currentlyEffective()
            ->where('role_name', 'Venue Custodian')
            ->forCustodianSchoolYear($event->school_year_id)
            ->orderByDesc('is_primary_admin')
            ->first();

        return [
            'user' => $assignment?->user,
            'source' => ['type' => 'venue_custodian_assignment', 'id' => $assignment?->id, 'venue_id' => $event->venue_id],
        ];
    }

    /**
     * @return array{user: ?User, source: array<string, mixed>}
     */
    private function fromOfficer(?OrganizationOfficer $officer): array
    {
        return [
            'user' => $officer?->user,
            'source' => [
                'type' => 'verified_officer_roster',
                'id' => $officer?->id,
                'roster_id' => $officer?->officer_roster_id,
            ],
        ];
    }

    /**
     * @param  list<string>  $roleNames
     * @return array{user: ?User, source: array<string, mixed>}|null
     */
    private function resolveInstitutionalAssignment(
        Event $event,
        array $roleNames,
        ?EventParticipationScope $subject,
    ): ?array {
        $schoolYear = $this->subjectSchoolYear($event, $subject);

        $assignment = AdminAssignment::query()
            ->with('user')
            ->currentlyEffective()
            ->whereIn('role_name', $roleNames)
            ->where(function ($query) use ($schoolYear): void {
                $query->whereNull('school_year_id');

                if ($schoolYear?->id) {
                    $query->orWhere('school_year_id', $schoolYear->id);
                }
            })
            ->orderByDesc('is_primary_admin')
            ->latest('approved_at')
            ->first();

        return $assignment ? $this->fromInstitutionalAssignment($assignment) : null;
    }

    /** @return array{user: ?User, source: array<string, mixed>} */
    private function fromInstitutionalAssignment(?AdminAssignment $assignment): array
    {
        return [
            'user' => $assignment?->user,
            'source' => [
                'type' => 'admin_assignment',
                'id' => $assignment?->id,
                'role_name' => $assignment?->role_name,
            ],
        ];
    }

    /**
     * @return array{user: ?User, source: array<string, mixed>}
     */
    private function fromUser(?User $user, string $type, string $label): array
    {
        return [
            'user' => $user,
            'source' => [
                'type' => $type,
                'label' => $label,
            ],
        ];
    }

    private function subjectOrganization(Event $event, ?EventParticipationScope $subject): Organization
    {
        return $subject?->organization ?: $event->organization;
    }

    private function subjectSchoolYear(Event $event, ?EventParticipationScope $subject): ?SchoolYear
    {
        return $subject?->schoolYear ?? $event->schoolYear ?? $this->governance->resolveActiveSchoolYear();
    }

    private function subjectDepartment(Event $event, ?EventParticipationScope $subject): ?Department
    {
        $organization = $this->subjectOrganization($event, $subject);

        return ($subject ? $subject->department : $event->department)
            ?? $organization->department
            ?? $organization->programs()->first()?->department;
    }

    private function subjectCollege(Event $event, ?EventParticipationScope $subject): ?College
    {
        return $this->subjectDepartment($event, $subject)?->college
            ?? $subject?->college
            ?? $this->subjectOrganization($event, $subject)->college;
    }

    /**
     * @return array<string, mixed>
     */
    private function scopeSnapshot(Event $event, ?EventParticipationScope $subject): array
    {
        $organization = $this->subjectOrganization($event, $subject);
        $schoolYear = $this->subjectSchoolYear($event, $subject);
        $college = $this->subjectCollege($event, $subject);
        $department = $this->subjectDepartment($event, $subject);
        $isParticipant = $subject !== null;

        return [
            'school_year_id' => $schoolYear?->id,
            'school_year_label' => $schoolYear?->label ?? ($isParticipant ? null : data_get($event->governance_snapshots, 'metadata.school_year_label')),
            'organization_id' => $organization?->id,
            'organization_name' => $isParticipant
                ? ($subject->participant_name_snapshot ?: $organization?->name)
                : ($event->organization_name_snapshot ?? $organization?->name),
            'organization_type' => $organization?->type,
            'college_id' => $college?->id,
            'college_name' => $isParticipant ? $college?->name : ($event->college_name_snapshot ?? $college?->name),
            'department_id' => $department?->id,
            'department_name' => $isParticipant ? $department?->name : ($event->department_name_snapshot ?? $department?->name),
            'venue_id' => $event->venue_id,
            'venue_name' => $event->venue?->displayName(),
            'event_domain' => $event->event_domain,
            'proposal_category' => $event->proposal_category,
            'location_type' => $event->location_type,
        ];
    }

    public function normalizeRoleKey(?string $roleKey): ?string
    {
        if (! $roleKey) {
            return null;
        }

        $normalized = str($roleKey)->lower()->replace([' ', '-'], '_')->toString();

        return match ($normalized) {
            'org_head', 'organization_president', 'president' => 'organization_head',
            'department_chair', 'department_chairperson', 'chair', 'chairperson' => 'dept_chair',
            'dean' => 'college_dean',
            'security', 'office_of_security' => 'chief_security',
            'osa_admin', 'super_admin_osa' => 'osa',
            'org_adviser', 'faculty_adviser' => 'adviser',
            default => $normalized,
        };
    }

    private function normalizeScopeKey(?string $scopeKey): ?string
    {
        return $scopeKey ? str($scopeKey)->lower()->replace([' ', '-'], '_')->toString() : null;
    }

    private function roleLabel(string $roleKey): string
    {
        return match ($roleKey) {
            'proponent' => 'Proponent',
            'organization_head' => 'Organization Head',
            'adviser' => 'Adviser',
            'dept_chair' => 'Department Chairperson',
            'college_dean' => 'College Dean',
            'chief_security' => 'Chief Security',
            'osa' => 'OSA',
            'venue_admin' => 'Venue Custodian',
            'venue_custodian' => 'Venue Custodian',
            default => str($roleKey)->replace('_', ' ')->title()->toString(),
        };
    }
}
