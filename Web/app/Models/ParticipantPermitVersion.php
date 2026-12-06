<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipantPermitVersion extends Model
{
    use HasUuids;

    protected $fillable = [
        'event_participation_scope_id', 'parent_permit_version_id', 'workflow_run_id',
        'version_number', 'verification_reference', 'participant_snapshot', 'approved_by',
        'approved_at', 'superseded_at', 'amendment_reason',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'participant_snapshot' => 'array',
            'approved_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (ParticipantPermitVersion $version): void {
            if (array_diff(array_keys($version->getDirty()), ['superseded_at', 'updated_at']) === []
                && $version->isDirty('superseded_at')
                && $version->getOriginal('superseded_at') === null
                && $version->superseded_at !== null) {
                return;
            }

            throw new DomainException('Participant Permit Versions are immutable.');
        });

        static::deleting(function (): void {
            throw new DomainException('Participant Permit Versions are immutable.');
        });
    }

    public function parentPermitVersion(): BelongsTo
    {
        return $this->belongsTo(EventPermitVersion::class, 'parent_permit_version_id');
    }
}
