<?php

namespace App\Models;

use Database\Factories\ProposalWorkflowRunFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ProposalWorkflowRun extends Model
{
    /** @use HasFactory<ProposalWorkflowRunFactory> */
    use HasFactory, HasUuids;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'event_id',
        'event_participation_scope_id',
        'template_version_id',
        'status',
        'started_by',
        'started_at',
        'submitted_at',
        'completed_at',
        'cancelled_at',
        'metadata',
    ];

    protected $attributes = [
        'status' => self::STATUS_IN_PROGRESS,
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** Nobody can decide, reassign, or resubmit steps of a rejected or cancelled proposal. */
    public const CLOSED_STATUSES = [self::STATUS_REJECTED, self::STATUS_CANCELLED];

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    /** @param Collection<string, ProposalWorkflowTask> $tasksByStep */
    public function organizationEndorsementIsPending(Collection $tasksByStep): bool
    {
        if (! data_get($this->metadata, 'submitter_based_endorsement')
            || ! ProposalProcessStep::requiresOrganizationEndorsement(data_get($this->metadata, 'organization_type'))) {
            return false;
        }

        return $tasksByStep->firstWhere('assigned_role', 'organization_head')?->satisfiesDependents($tasksByStep) !== true;
    }

    /** @return list<array<string, mixed>> */
    public function approvalMetadataSnapshot(): array
    {
        $this->loadMissing('tasks.approvalTrails.actor');

        return $this->tasks
            ->sortBy('display_order')
            ->flatMap(fn (ProposalWorkflowTask $task) => $task->approvalTrails
                ->sortBy([['decided_at', 'asc'], ['id', 'asc']])
                ->map(fn (ApprovalTrail $trail): array => [
                    'approval_trail_id' => $trail->id,
                    'workflow_task_id' => $task->id,
                    'step_key' => $task->step_key,
                    'step_title' => $task->title,
                    'assigned_role' => $trail->assigned_role,
                    'assigned_scope' => $trail->assigned_scope,
                    'decision' => $trail->decision,
                    'remarks' => $trail->remarks,
                    'reference_id' => $trail->reference_id,
                    'actor_id' => data_get($trail->metadata, 'actor_kind') === 'system' ? null : $trail->actor_id,
                    'triggered_by' => data_get($trail->metadata, 'triggered_by'),
                    'actor_name' => data_get($trail->metadata, 'actor_kind') === 'system' ? 'System' : $trail->actor?->name,
                    'actor_email' => data_get($trail->metadata, 'actor_kind') === 'system' ? null : $trail->actor?->email,
                    'decided_at' => $trail->decided_at?->toIso8601String(),
                ]))
            ->values()
            ->all();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function participationScope(): BelongsTo
    {
        return $this->belongsTo(EventParticipationScope::class, 'event_participation_scope_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(ProposalProcessTemplateVersion::class, 'template_version_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProposalWorkflowTask::class, 'workflow_run_id')->orderBy('display_order');
    }

    public function approvalTrails(): HasMany
    {
        return $this->hasMany(ApprovalTrail::class, 'workflow_run_id')
            ->latest('decided_at');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function revisionCycles(): HasMany
    {
        return $this->hasMany(ProposalRevisionCycle::class, 'workflow_run_id')->orderByDesc('cycle_number');
    }
}
