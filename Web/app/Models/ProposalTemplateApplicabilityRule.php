<?php

namespace App\Models;

use Database\Factories\ProposalTemplateApplicabilityRuleFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalTemplateApplicabilityRule extends Model
{
    /** @use HasFactory<ProposalTemplateApplicabilityRuleFactory> */
    use HasFactory, HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'template_version_id',
        'priority',
        'organizer_role',
        'organization_type',
        'college_id',
        'event_domain',
        'activity_category',
        'location_type',
        'is_default',
        'status',
        'effective_start',
        'effective_end',
    ];

    protected $attributes = [
        'priority' => 0,
        'is_default' => false,
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_default' => 'boolean',
            'effective_start' => 'datetime',
            'effective_end' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProposalTemplateApplicabilityRule $rule): void {
            if (in_array($rule->templateVersion?->status, [
                ProposalProcessTemplateVersion::STATUS_PUBLISHED,
                ProposalProcessTemplateVersion::STATUS_RETIRED,
            ], true)) {
                if ($rule->exists && $rule->getOriginal('status') === self::STATUS_ACTIVE
                    && $rule->status === self::STATUS_INACTIVE
                    && array_diff(array_keys($rule->getDirty()), ['status', 'updated_at']) === []) {
                    return;
                }
                throw new DomainException('Cannot modify applicability rules of a locked template version.');
            }
        });

        static::deleting(function (ProposalTemplateApplicabilityRule $rule): void {
            if (in_array($rule->templateVersion?->status, [
                ProposalProcessTemplateVersion::STATUS_PUBLISHED,
                ProposalProcessTemplateVersion::STATUS_RETIRED,
            ], true)) {
                throw new DomainException('Cannot delete applicability rules of a locked template version.');
            }
        });
    }

    public function scopeActiveOrganizerDefaults(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE)
            ->where('is_default', true)
            ->where(fn (Builder $roles) => $roles->whereNull('organizer_role')->orWhereIn('organizer_role', ['organizer', 'co_organizer']))
            ->where(fn (Builder $domains) => $domains->whereNull('event_domain')->orWhere('event_domain', '!=', 'hr'))
            ->where(fn (Builder $start) => $start->whereNull('effective_start')->orWhere('effective_start', '<=', now()))
            ->where(fn (Builder $end) => $end->whereNull('effective_end')->orWhere('effective_end', '>=', now()));
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(ProposalProcessTemplateVersion::class, 'template_version_id');
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class, 'college_id');
    }
}
