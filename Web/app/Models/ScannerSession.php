<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScannerSession extends Model
{
    use HasFactory, HasUuids;

    public const CLOSURE_ROUTINE = 'routine';

    public const CLOSURE_SECURITY = 'security';

    public const CLOSURE_LEGACY_UNRESOLVED = 'legacy_unresolved';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'event_id',
        'assignment_id',
        'event_participation_scope_id',
        'scanner_user_id',
        'token_id',
        'issued_by',
        'label',
        'device_id',
        'device_fingerprint_hash',
        'status',
        'issued_at',
        'activated_at',
        'expires_at',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
        'closure_kind',
        'routine_closed_at',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'routine_closed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'roster_downloaded_at' => 'datetime',
            'last_upload_rejected_count' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(EventScannerAssignment::class, 'assignment_id');
    }

    public function participationScope(): BelongsTo
    {
        return $this->belongsTo(EventParticipationScope::class, 'event_participation_scope_id');
    }

    public function scannerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanner_user_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function rawScans(): HasMany
    {
        return $this->hasMany(RawScan::class);
    }

    public function confirmedReceipts(): HasMany
    {
        $receipts = $this->rawScans();
        $scan = $receipts->getRelated();

        return $receipts->whereHas('scannerSession', function (Builder $session) use ($scan): void {
            $sessionScope = $session->qualifyColumn('event_participation_scope_id');
            $scanScope = $scan->qualifyColumn('event_participation_scope_id');
            $session->whereColumn($session->qualifyColumn('event_id'), $scan->qualifyColumn('event_id'))
                ->where(fn (Builder $query) => $query->whereColumn($sessionScope, $scanScope)
                    ->orWhere(fn (Builder $query) => $query->whereNull($sessionScope)->whereNull($scanScope)));
        });
    }

    public function allowsRoutineUpload(): bool
    {
        if ($this->closure_kind !== self::CLOSURE_ROUTINE || ! $this->routine_closed_at || ! $this->device_fingerprint_hash) {
            return false;
        }

        return ! $this->assignment_id || ($this->assignment && ! in_array($this->assignment->closure_kind, [
            EventScannerAssignment::CLOSURE_SECURITY,
            EventScannerAssignment::CLOSURE_LEGACY_UNRESOLVED,
        ], true));
    }

    public function deviceLossIncident(): BelongsTo
    {
        return $this->belongsTo(AuditLog::class, 'device_loss_audit_log_id');
    }
}
