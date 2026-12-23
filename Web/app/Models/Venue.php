<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Venue extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'building_id', 'name', 'campus_location', 'college_id', 'managing_office',
        'inquiry_instructions', 'is_active', 'retired_at',
    ];

    public const DUPLICATE_NAME_MESSAGE = 'A space with this name already exists in this building.';

    protected $hidden = ['normalized_name', 'normalized_campus', 'legacy_name_collision'];

    protected static function booted(): void
    {
        static::saving(function (Venue $venue): void {
            if ($venue->exists && ! $venue->isDirty(['name', 'building_id', 'campus_location'])) {
                return;
            }

            $venue->name = trim($venue->name);
            $venue->campus_location = trim($venue->campus_location);

            if ($venue->exists && ! $venue->isDirty(['name', 'building_id', 'campus_location'])) {
                return;
            }

            $venue->normalized_name = self::normalizeCatalogKey($venue->name);
            $venue->normalized_campus = self::normalizeCatalogKey($venue->campus_location);

            if (self::query()
                ->where('normalized_name', $venue->normalized_name)
                ->where('building_id', $venue->building_id)
                ->when($venue->exists, fn (Builder $query) => $query->whereKeyNot($venue->getKey()))
                ->exists()) {
                throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME_MESSAGE]);
            }

            $venue->legacy_name_collision = false;
        });
    }

    public static function normalizeCatalogKey(string $value): string
    {
        $withoutPunctuation = preg_replace('/\p{P}+/u', '', mb_strtolower($value));

        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $withoutPunctuation));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'retired_at' => 'datetime'];
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(VenueBuilding::class);
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return $query->active()->whereHas('building', fn (Builder $building) => $building->active());
    }

    public function label(): string
    {
        $building = $this->building->name;

        return self::normalizeCatalogKey($this->name) === self::normalizeCatalogKey($building)
            ? $this->name
            : $this->name.', '.$building;
    }

    /** The space's own instructions, or its building's when it has none. */
    public function effectiveInquiryInstructions(): ?string
    {
        return $this->inquiry_instructions ?: $this->building->inquiry_instructions;
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function custodianAssignments(): BelongsToMany
    {
        return $this->belongsToMany(AdminAssignment::class, 'building_custodian_assignments', 'building_id', 'admin_assignment_id', 'building_id')->withTimestamps();
    }

    public function permitVersions(): HasMany
    {
        return $this->hasMany(EventPermitVersion::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Venues assigned to the user through a currently effective Venue Custodian assignment. */
    public function scopeInCustodyOf(Builder $query, User $user): Builder
    {
        return $query->whereHas('custodianAssignments', fn (Builder $assignment) => $assignment
            ->currentVenueCustodian()
            ->where('user_id', $user->id));
    }

    public function displayName(): string
    {
        return $this->label().' — '.$this->campus_location;
    }
}
