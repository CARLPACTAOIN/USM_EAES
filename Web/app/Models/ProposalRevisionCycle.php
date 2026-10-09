<?php

namespace App\Models;

use Database\Factories\ProposalRevisionCycleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProposalRevisionCycle extends Model
{
    /** @use HasFactory<ProposalRevisionCycleFactory> */
    use HasFactory, HasUuids;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_SUBMITTED = 'submitted_for_confirmation';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = ['workflow_run_id', 'cycle_number', 'status', 'opened_by_task_id', 'organizer_user_id', 'confirmation_owner_id', 'overall_remarks', 'baseline', 'opened_at', 'resubmitted_at', 'closed_at', 'completed_at', 'metadata'];

    protected function casts(): array
    {
        return ['baseline' => 'array', 'metadata' => 'array', 'opened_at' => 'datetime', 'resubmitted_at' => 'datetime', 'closed_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function workflowRun(): BelongsTo
    {
        return $this->belongsTo(ProposalWorkflowRun::class);
    }

    public function openedByTask(): BelongsTo
    {
        return $this->belongsTo(ProposalWorkflowTask::class, 'opened_by_task_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProposalRevisionItem::class, 'revision_cycle_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ProposalRevisionChange::class, 'revision_cycle_id');
    }
}
