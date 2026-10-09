<?php

namespace App\Models;

use Database\Factories\ProposalRevisionItemTransitionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalRevisionItemTransition extends Model
{
    /** @use HasFactory<ProposalRevisionItemTransitionFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['revision_item_id', 'status', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function revisionItem(): BelongsTo
    {
        return $this->belongsTo(ProposalRevisionItem::class, 'revision_item_id');
    }
}
