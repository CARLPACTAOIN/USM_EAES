<?php

namespace App\Models;

use Database\Factories\SchoolYearFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SchoolYear extends Model
{
    /** @use HasFactory<SchoolYearFactory> */
    use HasFactory, HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'label',
        'starts_on',
        'ends_on',
        'status',
        'activated_at',
        'activated_by',
        'closed_at',
        'closed_by',
        'transition_started_at',
        'transition_ends_at',
        'transition_opened_by',
        'transition_closed_at',
        'transition_closed_by',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'activated_at' => 'datetime',
            'closed_at' => 'datetime',
            'transition_started_at' => 'datetime',
            'transition_ends_at' => 'date',
            'transition_closed_at' => 'datetime',
        ];
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transitionOpenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transition_opened_by');
    }

    public function transitionClosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transition_closed_by');
    }

    public static function active(): ?self
    {
        return self::query()
            ->where('status', self::STATUS_ACTIVE)
            ->latest('activated_at')
            ->first();
    }

    /**
     * The next School Year whose verified officers take over while the active year's transition is open
     * (PRD 1.3, walkthrough F-086).
     */
    public static function incomingDuringTransition(): ?self
    {
        $active = self::active();

        if (! $active?->isTransitionOpen()) {
            return null;
        }

        return self::query()
            ->where('status', self::STATUS_DRAFT)
            ->whereDate('starts_on', '>', $active->starts_on)
            ->oldest('starts_on')
            ->first();
    }

    /**
     * The earliest day approver authority may start. An activated year counts from today even when its
     * calendar start is still ahead, so every approver OSA appoints can act at once.
     */
    public function authorityStartsOn(): Carbon
    {
        return $this->status === self::STATUS_ACTIVE && $this->starts_on->isFuture() ? today() : $this->starts_on;
    }

    public function isTransitionOpen(): bool
    {
        return $this->transition_started_at !== null && $this->transition_closed_at === null;
    }

    public static function overlaps(string $start, string $end, ?self $except = null): bool
    {
        return self::query()
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->where('starts_on', '<=', $end)
            ->where('ends_on', '>=', $start)
            ->exists();
    }

    public function officerRosters(): HasMany
    {
        return $this->hasMany(OrganizationOfficerRoster::class);
    }
}
