<?php

namespace App\Models;

use Database\Factories\ProposalRevisionItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProposalRevisionItem extends Model
{
    /** @use HasFactory<ProposalRevisionItemFactory> */
    use HasFactory, HasUuids;

    public const STATUS_NEEDS_CORRECTION = 'needs_correction';

    public const STATUS_CHANGE_DETECTED = 'change_detected';

    public const STATUS_SUBMITTED_FOR_CONFIRMATION = 'submitted_for_confirmation';

    public const STATUS_CONFIRMED = 'confirmed';

    protected $fillable = ['revision_cycle_id', 'workflow_task_id', 'target_type', 'target_key', 'target_label', 'target_description', 'target_anchor', 'item_note', 'organizer_response', 'baseline', 'target_fingerprint', 'status', 'addressed_at', 'submitted_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['baseline' => 'array', 'addressed_at' => 'datetime', 'submitted_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function revisionCycle(): BelongsTo
    {
        return $this->belongsTo(ProposalRevisionCycle::class, 'revision_cycle_id');
    }

    public function workflowTask(): BelongsTo
    {
        return $this->belongsTo(ProposalWorkflowTask::class);
    }

    public function transitions(): HasMany
    {
        return $this->hasMany(ProposalRevisionItemTransition::class, 'revision_item_id')->oldest('occurred_at');
    }
}
