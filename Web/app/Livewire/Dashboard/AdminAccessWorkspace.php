<?php

namespace App\Livewire\Dashboard;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Organization;
use App\Models\OsaAuthorityOverride;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AdminAccessWorkspace extends Component
{
    use WithPagination;

    private const AUDIT_ACTIONS = [
        'create-admin-assignment',
        'revoke-admin-assignment',
        'expire-admin-assignment',
        'approve-admin-application',
        'reject-admin-application',
        'create-department',
        'update-department',
        'create-program',
        'update-program',
        'create-school-year',
        'update-school-year',
        'delete-school-year',
        'activate-school-year',
        'open-school-year-transition',
        'close-school-year-transition',
        'create-organization',
        'update-organization',
        'update-organization-logo',
        'delete-organization-logo',
        'execute-osa-authority-override',
    ];

    private const AUDIT_ACTION_LABELS = [
        'create-admin-assignment' => 'Assignment activated',
        'revoke-admin-assignment' => 'Assignment revoked',
        'expire-admin-assignment' => 'Assignment expired',
        'approve-admin-application' => 'Admin Application Approved',
        'reject-admin-application' => 'Admin Application Rejected',
        'create-department' => 'Department Created',
        'update-department' => 'Department Updated',
        'create-program' => 'Program created',
        'update-program' => 'Program updated',
        'create-school-year' => 'School Year Created',
        'update-school-year' => 'School Year Updated',
        'delete-school-year' => 'School Year Deleted',
        'activate-school-year' => 'School Year Activated',
        'open-school-year-transition' => 'School Year Transition Opened',
        'close-school-year-transition' => 'School Year Transition Closed',
        'create-organization' => 'Organization Created',
        'update-organization' => 'Organization Updated',
        'update-organization-logo' => 'Organization Logo Updated',
        'delete-organization-logo' => 'Organization Logo Deleted',
        'execute-osa-authority-override' => 'OSA override',
    ];

    private const TABS = [
        'organization-admins' => 'Organization admins',
        'approvers' => 'Approvers',
        'osa-staff' => 'OSA staff',
        'overrides' => 'Overrides',
        'audit-history' => 'Audit history',
    ];

    #[Locked]
    #[Url(as: 'tab', keep: true)]
    public string $activeTab = 'organization-admins';

    #[Url(as: 'assign_search', except: '')]
    public string $assignSearch = '';

    #[Url(as: 'assign_role', except: '')]
    public string $assignRole = '';

    #[Url(as: 'assign_status', except: '')]
    public string $assignStatus = '';

    #[Url(as: 'assign_term', except: '')]
    public string $assignTerm = '';

    #[Url(as: 'override_search', except: '')]
    public string $overrideSearch = '';

    #[Url(as: 'override_action', except: '')]
    public string $overrideAction = '';

    #[Url(as: 'override_status', except: '')]
    public string $overrideStatus = '';

    #[Url(as: 'audit_search', except: '')]
    public string $auditSearch = '';

    #[Url(as: 'audit_action', except: '')]
    public string $auditAction = '';

    #[Url(as: 'audit_from', except: '')]
    public string $auditFrom = '';

    #[Url(as: 'audit_to', except: '')]
    public string $auditTo = '';

    public array $revokeReasons = [];

    /** The one revoke dialog shows this assignment. */
    #[Locked]
    public ?string $revokingAssignmentId = null;

    public ?string $notice = null;

    public ?string $errorNotice = null;

    public function mount(string $initialTab = 'organization-admins'): void
    {
        $this->authorizeOsa();
        $this->activeTab = array_key_exists($initialTab, self::TABS) ? $initialTab : 'organization-admins';

        $this->assignSearch = trim((string) request('assign_search', $this->assignSearch));
        $this->assignRole = (string) request('assign_role', $this->assignRole);
        $this->assignStatus = (string) request('assign_status', $this->assignStatus);
        $this->assignTerm = (string) request('assign_term', $this->assignTerm);
        $this->overrideSearch = trim((string) request('override_search', $this->overrideSearch));
        $this->overrideAction = (string) request('override_action', $this->overrideAction);
        $this->overrideStatus = (string) request('override_status', $this->overrideStatus);
        $this->auditSearch = trim((string) request('audit_search', $this->auditSearch));
        $this->auditAction = (string) request('audit_action', $this->auditAction);
        $this->auditFrom = (string) request('audit_from', $this->auditFrom);
        $this->auditTo = (string) request('audit_to', $this->auditTo);
    }

    public function setTab(string $tab): void
    {
        $this->authorizeOsa();

        if (! array_key_exists($tab, self::TABS)) {
            return;
        }

        $this->activeTab = $tab;
        $this->revokingAssignmentId = null;

        if ($this->assignRole !== '' && ! in_array($this->assignRole, $this->assignmentRoles(), true)) {
            $this->assignRole = '';
        }
    }

    public function updated(string $property): void
    {
        $this->notice = null;
        $this->errorNotice = null;

        if (str_starts_with($property, 'assign')) {
            $this->resetPage($this->assignmentPageName());
        }

        if (str_starts_with($property, 'override')) {
            $this->resetPage('overridesPage');
        }

        if (str_starts_with($property, 'audit')) {
            $this->resetPage('auditPage');
        }
    }

    public function clearAssignmentFilters(): void
    {
        $this->assignSearch = '';
        $this->assignRole = '';
        $this->assignStatus = '';
        $this->assignTerm = '';
        $this->resetPage($this->assignmentPageName());
    }

    public function clearOverrideFilters(): void
    {
        $this->overrideSearch = '';
        $this->overrideAction = '';
        $this->overrideStatus = '';
        $this->resetPage('overridesPage');
    }

    public function clearAuditFilters(): void
    {
        $this->auditSearch = '';
        $this->auditAction = '';
        $this->auditFrom = '';
        $this->auditTo = '';
        $this->resetPage('auditPage');
    }

    public function expireAssignment(string $assignmentId): void
    {
        $this->resetFeedback();
        $this->authorizeOsa();

        $assignment = AdminAssignment::with('user')->findOrFail($assignmentId);
        abort_if($assignment->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION, 404);

        if ($assignment->status !== AdminAssignment::STATUS_ACTIVE) {
            $this->errorNotice = 'Only active admin assignments can be expired.';

            return;
        }

        app(AdminAssignmentService::class)->expireAssignment($assignment, auth()->user());
        $this->notice = 'Admin assignment expired.';
    }

    public function confirmRevoke(string $assignmentId): void
    {
        $this->authorizeOsa();
        $this->resetErrorBag();
        $this->revokingAssignmentId = AdminAssignment::findOrFail($assignmentId)->id;
        $this->dispatch('open-modal', id: 'revoke-assignment-modal');
    }

    public function revokeAssignment(string $assignmentId): void
    {
        $this->resetFeedback();
        $this->authorizeOsa();

        $assignment = AdminAssignment::with('user')->findOrFail($assignmentId);
        abort_if($assignment->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION, 404);

        if ($assignment->status !== AdminAssignment::STATUS_ACTIVE) {
            $this->errorNotice = 'Only active admin assignments can be revoked.';

            return;
        }

        $reason = trim((string) ($this->revokeReasons[$assignmentId] ?? 'Revoked by OSA'));

        if (mb_strlen($reason) > 1000) {
            $this->addError("revokeReasons.{$assignmentId}", 'The reason must not exceed 1000 characters.');

            return;
        }

        app(AdminAssignmentService::class)->revokeAssignment(
            $assignment,
            auth()->user(),
            $reason !== '' ? $reason : null
        );

        unset($this->revokeReasons[$assignmentId]);
        $this->notice = 'Admin assignment revoked.';
        $this->revokingAssignmentId = null;
        $this->dispatch('close-modal', id: 'revoke-assignment-modal');
    }

    public function render()
    {
        $this->authorizeOsa();

        $data = match ($this->activeTab) {
            'organization-admins', 'approvers', 'osa-staff' => [
                'assignments' => $this->assignmentQuery()->paginate(
                    $this->activeTab === 'approvers' ? 10 : 15,
                    pageName: $this->assignmentPageName(),
                ),
                'adminRoles' => $this->assignmentRoles(),
                'activeOsaIds' => $this->activeTab === 'osa-staff'
                    ? app(AdminAssignmentService::class)->activeOsaAssignments()->pluck('id')->all()
                    : [],
            ],
            'overrides' => [
                'overrides' => $this->overrideQuery()->paginate(12, pageName: 'overridesPage'),
                'overrideActions' => OsaAuthorityOverride::actions(),
            ],
            'audit-history' => $this->auditData(),
        };

        return view('livewire.dashboard.admin-access-workspace', $data + [
            'tabs' => self::TABS,
            'revokingAssignment' => $this->revokingAssignmentId
                ? AdminAssignment::with('user')->find($this->revokingAssignmentId)
                : null,
        ]);
    }

    private function assignmentPageName(): string
    {
        return match ($this->activeTab) {
            'approvers' => 'appointments_page',
            'osa-staff' => 'osaPage',
            default => 'assignmentsPage',
        };
    }

    private function assignmentRoles(): array
    {
        return match ($this->activeTab) {
            'approvers' => [...array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS), 'Venue Custodian'],
            'osa-staff' => [AdminAssignmentService::OSA_ROLE],
            default => array_diff(AdminAssignmentService::ADMIN_ROLES, [AdminAssignmentService::OSA_ROLE, 'Venue Custodian']),
        };
    }

    private function auditData(): array
    {
        $auditLogs = $this->auditQuery()->paginate(12, pageName: 'auditPage');
        [$auditUsers, $auditOrganizations, $auditColleges] = $this->resolveAuditContext($auditLogs);

        return compact('auditLogs', 'auditUsers', 'auditOrganizations', 'auditColleges') + [
            'auditActions' => self::AUDIT_ACTIONS,
            'auditActionLabels' => self::AUDIT_ACTION_LABELS,
        ];
    }

    private function assignmentQuery(): Builder
    {
        $currentAy = $this->defaultAcademicYear();
        $assignSearch = trim($this->assignSearch);

        return AdminAssignment::with(['user', 'organization', 'college', 'department', 'schoolYear'])
            ->when($this->activeTab === 'approvers', function (Builder $query) {
                $query->where(fn (Builder $scope) => $scope
                    ->where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)
                    ->orWhere('role_name', 'Venue Custodian'));
            }, function (Builder $query) {
                $query->whereIn('role_name', $this->assignmentRoles());
            })
            ->when(in_array($this->assignRole, $this->assignmentRoles(), true), function ($query) {
                $query->where('role_name', $this->assignRole);
            })
            ->when(in_array($this->assignStatus, ['active', 'expired', 'revoked'], true), function ($query) {
                $query->where('status', $this->assignStatus);
            })
            ->when($this->assignTerm === 'current', function ($query) use ($currentAy) {
                $query->where('academic_year', $currentAy);
            })
            ->when($this->assignTerm === 'previous', function ($query) use ($currentAy) {
                $query->where('academic_year', '!=', $currentAy);
            })
            ->when($assignSearch !== '', function ($query) use ($assignSearch) {
                $needle = '%'.mb_strtolower($assignSearch).'%';
                $query->where(function ($inner) use ($needle) {
                    $inner->whereHas('user', function ($userQuery) use ($needle) {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                    })
                        ->orWhereHas('organization', function ($organizationQuery) use ($needle) {
                            $organizationQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(acronym) LIKE ?', [$needle]);
                        })
                        ->orWhereHas('college', function ($collegeQuery) use ($needle) {
                            $collegeQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(code) LIKE ?', [$needle]);
                        })
                        ->orWhereRaw('LOWER(role_name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(position_title) LIKE ?', [$needle]);
                });
            })
            ->when($this->activeTab === 'osa-staff', fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [AdminAssignment::STATUS_ACTIVE]))
            ->latest($this->activeTab === 'approvers' ? 'approved_at' : 'created_at');
    }

    private function overrideQuery(): Builder
    {
        $overrideSearch = trim($this->overrideSearch);

        return OsaAuthorityOverride::with(['targetUser', 'organization', 'college', 'schoolYear', 'actor', 'projectedAssignment'])
            ->when(in_array($this->overrideAction, OsaAuthorityOverride::actions(), true), function ($query) {
                $query->where('action', $this->overrideAction);
            })
            ->when(in_array($this->overrideStatus, [OsaAuthorityOverride::STATUS_ACTIVE], true), function ($query) {
                $query->where('status', $this->overrideStatus);
            })
            ->when($overrideSearch !== '', function ($query) use ($overrideSearch) {
                $needle = '%'.mb_strtolower($overrideSearch).'%';
                $query->where(function ($inner) use ($needle) {
                    $inner->whereRaw('LOWER(action) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(role_name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(reason) LIKE ?', [$needle])
                        ->orWhereHas('targetUser', function ($userQuery) use ($needle) {
                            $userQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                        })
                        ->orWhereHas('organization', function ($organizationQuery) use ($needle) {
                            $organizationQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(acronym) LIKE ?', [$needle]);
                        });
                });
            })
            ->latest();
    }

    private function auditQuery()
    {
        $auditSearch = trim($this->auditSearch);

        return AuditLog::with('admin')
            ->whereIn('action', self::AUDIT_ACTIONS)
            ->when(in_array($this->auditAction, self::AUDIT_ACTIONS, true), function ($query) {
                $query->where('action', $this->auditAction);
            })
            ->when($this->isDateString($this->auditFrom), function ($query) {
                $query->whereDate('created_at', '>=', $this->auditFrom);
            })
            ->when($this->isDateString($this->auditTo), function ($query) {
                $query->whereDate('created_at', '<=', $this->auditTo);
            })
            ->when($auditSearch !== '', function ($query) use ($auditSearch) {
                $needle = '%'.mb_strtolower($auditSearch).'%';
                $query->where(function ($inner) use ($needle) {
                    $inner->whereRaw('LOWER(action) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(CAST(details AS TEXT)) LIKE ?', [$needle])
                        ->orWhereHas('admin', function ($adminQuery) use ($needle) {
                            $adminQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                        });
                });
            })
            ->latest();
    }

    private function resolveAuditContext($auditLogs): array
    {
        $userIds = [];
        $organizationIds = [];
        $collegeIds = [];

        foreach ($auditLogs as $log) {
            $details = $log->details ?? [];

            if (! empty($details['user_id'])) {
                $userIds[] = $details['user_id'];
            }

            if (! empty($details['organization_id'])) {
                $organizationIds[] = $details['organization_id'];
            }

            if (! empty($details['college_id'])) {
                $collegeIds[] = $details['college_id'];
            }
        }

        return [
            User::whereIn('id', array_unique($userIds))->get()->keyBy('id'),
            Organization::whereIn('id', array_unique($organizationIds))->get()->keyBy('id'),
            College::whereIn('id', array_unique($collegeIds))->get()->keyBy('id'),
        ];
    }

    private function authorizeOsa(): void
    {
        abort_unless(auth()->user()?->hasRole(AdminAssignmentService::OSA_ROLE), 403);
    }

    private function resetFeedback(): void
    {
        $this->notice = null;
        $this->errorNotice = null;
        $this->resetErrorBag();
    }

    private function defaultAcademicYear(): ?string
    {
        return SchoolYear::active()?->label;
    }

    private function isDateString(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }
}
