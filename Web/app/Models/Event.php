<?php

namespace App\Models;

use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Event extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $attributes = ['approval_mode' => 'ppa'];

    public function isInternal(): bool
    {
        return $this->approval_mode === 'internal';
    }

    /** Apply before any broader tenant, adviser or OSA permissions. */
    public function scopeVisibleTo(Builder $query, ?AdminScope $scope): Builder
    {
        return $query->where(function (Builder $events) use ($scope): void {
            $events->where('approval_mode', 'ppa');
            if ($year = $scope?->internalYearId()) {
                $events->orWhere(fn (Builder $own) => $own
                    ->where('organization_id', $scope->organizationId)
                    ->where('school_year_id', $year));
            }
        });
    }

    public function internalMembers(): Builder
    {
        return User::query()->whereIn('users.id', OrganizationMembership::query()
            ->select('user_id')->where('organization_id', $this->organization_id)
            ->where('school_year_id', $this->school_year_id)
            ->where('status', OrganizationMembership::STATUS_ACTIVE));
    }

    protected $fillable = [
        'organization_id',
        'school_year_id',
        'department_id',
        'parent_event_id',
        'title',
        'proposal_category',
        'status', // Proposal workflow: "draft", "submitted", "under_review", "revision_requested", "approved", "rejected", "completed", "cancelled"
        'college_name_snapshot',
        'department_name_snapshot',
        'program_name_snapshot',
        'organization_name_snapshot',
        'proponent_name_snapshot',
        'proponent_user_id',
        'org_head_user_id',
        'dept_chair_user_id',
        'college_dean_user_id',
        'governance_snapshots',
        'lifecycle_phase',
        'event_domain',
        'start_date',
        'end_date',
        'location_type',
        'venue_id',
        'location_details',
        'venue_confirmation_office',
        'venue_confirmation_date',
        'venue_confirmation_reference_number',
        'venue_confirmation_document_path',
        'venue_confirmation_document_original_name',
        'permit_version',
        'pending_venue_amendment_reason',
        'target_demographics',
        'budget_allocations',
        'proposal_document_path',
        'proposal_document_original_name',
        'resolution_number',
        'society_late_threshold_min',
        'general_competition_threshold_min',
        'event_late_cutoff_min',
        'left_early_buffer_min',
        'evaluation_open',
        'evaluation_form_version_id',
    ];

    protected function casts(): array
    {
        return [
            'internal_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'start_date' => 'date',
            'end_date' => 'date',
            'venue_confirmation_date' => 'date',
            'permit_version' => 'integer',
            'target_demographics' => 'array',
            'budget_allocations' => 'array',
            'evaluation_open' => 'boolean',
            'event_late_cutoff_min' => 'integer',
            'society_late_threshold_min' => 'integer',
            'general_competition_threshold_min' => 'integer',
            'left_early_buffer_min' => 'integer',
            'governance_snapshots' => 'array',
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isFromClosedSchoolYear(): bool
    {
        return $this->schoolYear?->status === SchoolYear::STATUS_CLOSED;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function proponent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proponent_user_id');
    }

    public function organizationHead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'org_head_user_id');
    }

    public function departmentChairperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dept_chair_user_id');
    }

    public function collegeDean(): BelongsTo
    {
        return $this->belongsTo(User::class, 'college_dean_user_id');
    }

    public function getCollegeSnapshotAttribute(): ?string
    {
        return $this->college_name_snapshot;
    }

    public function getDepartmentSnapshotAttribute(): ?string
    {
        return $this->department_name_snapshot;
    }

    public function getProgramSnapshotAttribute(): ?string
    {
        return $this->program_name_snapshot;
    }

    public function getOrganizationSnapshotAttribute(): ?string
    {
        return $this->organization_name_snapshot;
    }

    public function getProponentSnapshotAttribute(): ?string
    {
        return $this->proponent_name_snapshot;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function permitVersions(): HasMany
    {
        return $this->hasMany(EventPermitVersion::class)->orderByDesc('version_number');
    }

    public function currentPermitVersion(): HasOne
    {
        return $this->hasOne(EventPermitVersion::class)
            ->whereNull('superseded_at')
            ->orderByDesc('version_number');
    }

    public function canonicalPpaPacket(): HasOne
    {
        return $this->hasOne(CanonicalPpaPacket::class)
            ->whereNull('event_participation_scope_id');
    }

    public function participantPpaPackets(): HasMany
    {
        return $this->hasMany(CanonicalPpaPacket::class)
            ->whereNotNull('event_participation_scope_id');
    }

    public function canonicalPpaPackets(): HasMany
    {
        return $this->hasMany(CanonicalPpaPacket::class);
    }

    public function requiresVenueConfirmation(): bool
    {
        return ! $this->isInternal() && $this->event_domain !== 'hr';
    }

    public function parentEvent(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'parent_event_id');
    }

    public function subEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'parent_event_id');
    }

    public function eventDays(): HasMany
    {
        return $this->hasMany(EventDay::class);
    }

    public function rawScans(): HasMany
    {
        return $this->hasMany(RawScan::class);
    }

    public function scannerSessions(): HasMany
    {
        return $this->hasMany(ScannerSession::class);
    }

    public function scannerAssignments(): HasMany
    {
        return $this->hasMany(EventScannerAssignment::class);
    }

    public function participationScopes(): HasMany
    {
        return $this->hasMany(EventParticipationScope::class);
    }

    public function lateCutoffMinutesFor(?EventParticipationScope $scope = null): int
    {
        if ($this->event_late_cutoff_min !== null) {
            return (int) $this->event_late_cutoff_min;
        }

        if ($scope?->late_cutoff_min !== null) {
            return (int) $scope->late_cutoff_min;
        }

        return (int) ($this->society_late_threshold_min ?? 15);
    }

    public function usesRosterProponent(): bool
    {
        return $this->event_domain !== 'hr' && ProposalProcessStep::requiresOrganizationEndorsement(
            data_get($this->governance_snapshots, 'metadata.proponent_organization_type') ?? $this->organization?->type
        );
    }

    public function organizerParticipationScope(): HasOne
    {
        return $this->hasOne(EventParticipationScope::class)
            ->where('participation_role', EventParticipationScope::ROLE_ORGANIZER);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function evaluationFormVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationFormVersion::class, 'evaluation_form_version_id');
    }

    public function evaluationFormVersions(): HasMany
    {
        return $this->hasMany(EvaluationFormVersion::class);
    }

    public function workflowRun(): HasOne
    {
        return $this->hasOne(ProposalWorkflowRun::class)
            ->whereNull('event_participation_scope_id');
    }

    public function workflowRuns(): HasMany
    {
        return $this->hasMany(ProposalWorkflowRun::class);
    }
}
