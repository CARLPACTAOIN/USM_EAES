<?php

namespace App\Models;

use Database\Factories\ProposalRevisionChangeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalRevisionChange extends Model
{
    /** @use HasFactory<ProposalRevisionChangeFactory> */
    use HasFactory, HasUuids;

    public const TYPE_PACKET_FIELD = 'packet_field';

    public const TYPE_ATTACHMENT = 'attachment';

    protected $fillable = ['revision_cycle_id', 'change_type', 'field_key', 'before_value', 'after_value'];

    protected function casts(): array
    {
        return ['before_value' => 'array', 'after_value' => 'array'];
    }

    public function revisionCycle(): BelongsTo
    {
        return $this->belongsTo(ProposalRevisionCycle::class, 'revision_cycle_id');
    }
}
