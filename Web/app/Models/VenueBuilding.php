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

class VenueBuilding extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name', 'campus_location', 'college_id', 'managing_office',
        'inquiry_instructions', 'is_active', 'retired_at',
    ];

    public const DUPLICATE_NAME_MESSAGE = 'A building with this name already exists at this campus.';

    protected $hidden = ['normalized_name', 'normalized_campus', 'legacy_name_collision'];

    protected static function booted(): void
    {
        static::saving(function (VenueBuilding $building): void {
            if ($building->exists && ! $building->isDirty(['name', 'campus_location'])) {
                return;
            }

            $building->name = trim($building->name);
            $building->campus_location = trim($building->campus_location);

            if ($building->exists && ! $building->isDirty(['name', 'campus_location'])) {
                return;
            }

            $building->normalized_name = Venue::normalizeCatalogKey($building->name);
            $building->normalized_campus = Venue::normalizeCatalogKey($building->campus_location);

            if (self::query()
                ->where('normalized_name', $building->normalized_name)
                ->where('normalized_campus', $building->normalized_campus)
                ->when($building->exists, fn (Builder $query) => $query->whereKeyNot($building->getKey()))
                ->exists()) {
                throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME_MESSAGE]);
            }

            $building->legacy_name_collision = false;
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'retired_at' => 'datetime'];
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Venue::class, 'building_id');
    }

    public function custodianAssignments(): BelongsToMany
    {
        return $this->belongsToMany(AdminAssignment::class, 'building_custodian_assignments', 'building_id')->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Buildings assigned to the user through a currently effective Venue Custodian assignment. */
    public function scopeInCustodyOf(Builder $query, User $user): Builder
    {
        return $query->whereHas('custodianAssignments', fn (Builder $assignment) => $assignment
            ->currentVenueCustodian()
            ->where('user_id', $user->id));
    }

    public function displayName(): string
    {
        return $this->name.' — '.$this->campus_location;
    }
}
