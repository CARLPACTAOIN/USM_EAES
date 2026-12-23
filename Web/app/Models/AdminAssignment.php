<?php

namespace App\Models;

use App\Services\AdminAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAssignment extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    public const SOURCE_VERIFIED_OFFICER = 'verified_officer';

    public const SOURCE_OSA_OVERRIDE = 'osa_override';

    public const SOURCE_OSA_DESIGNATION = 'osa_designation';

    public const YEAR_UNASSIGNED = 'Unassigned';

    protected $fillable = [
        'user_id',
        'role_name',
        'organization_id',
        'college_id',
        'department_id',
        'school_year_id',
        'academic_year',
        'term_start',
        'term_end',
        'position_title',
        'source_type',
        'source_id',
        'status',
        'is_primary_admin',
        'approved_by',
        'approved_at',
        'revoked_by',
        'revoked_at',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'term_start' => 'date',
            'term_end' => 'date',
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
            'is_primary_admin' => 'boolean',
        ];
    }

    /** Year-less, or active-year authority for the given year. Active-year authority also covers a closed year. */
    public function scopeForCustodianSchoolYear(Builder $query, ?string $schoolYearId): Builder
    {
        return $query->where(function (Builder $query) use ($schoolYearId): void {
            $query->whereNull('school_year_id');

            if ($schoolYearId) {
                $closed = SchoolYear::query()->whereKey($schoolYearId)->where('status', SchoolYear::STATUS_CLOSED)->exists();
                $query->orWhere(fn (Builder $year) => $year
                    ->when(! $closed, fn (Builder $exact) => $exact->where('school_year_id', $schoolYearId))
                    ->whereHas('schoolYear', fn (Builder $active) => $active->where('status', SchoolYear::STATUS_ACTIVE)));
            }
        });
    }

    /** Custodian assignments in force today; like other yearly authority, they lapse when their school year closes. */
    public function scopeCurrentVenueCustodian(Builder $query): Builder
    {
        return $query->currentlyEffective()
            ->where('role_name', 'Venue Custodian')
            ->where(fn (Builder $year) => $year->whereNull('school_year_id')
                ->orWhereHas('schoolYear', fn (Builder $active) => $active->where('status', SchoolYear::STATUS_ACTIVE)));
    }

    public function scopeCurrentlyEffective(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where(fn (Builder $term) => $term->whereNull('term_start')->orWhereDate('term_start', '<=', $today))
            ->where(fn (Builder $term) => $term->whereNull('term_end')->orWhereDate('term_end', '>=', $today));
    }

    public function scopeEffectiveOsa(Builder $query): Builder
    {
        return $query->currentlyEffective()->where('role_name', AdminAssignmentService::OSA_ROLE);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
