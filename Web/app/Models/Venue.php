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
        'name', 'campus_location', 'college_id', 'managing_office',
        'inquiry_instructions', 'is_active', 'retired_at',
    ];

    public const DUPLICATE_NAME_MESSAGE = 'A venue with this name already exists at this campus.';

    protected $hidden = ['normalized_name', 'normalized_campus', 'legacy_name_collision'];

    protected static function booted(): void
    {
        static::saving(function (Venue $venue): void {
            if ($venue->exists && ! $venue->isDirty(['name', 'campus_location'])) {
                return;
            }

            $venue->name = trim($venue->name);
            $venue->campus_location = trim($venue->campus_location);

            if ($venue->exists && ! $venue->isDirty(['name', 'campus_location'])) {
                return;
            }

            $venue->normalized_name = self::normalizeCatalogKey($venue->name);
            $venue->normalized_campus = self::normalizeCatalogKey($venue->campus_location);

            if (self::query()
                ->where('normalized_name', $venue->normalized_name)
                ->where('normalized_campus', $venue->normalized_campus)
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
        return $this->belongsToMany(AdminAssignment::class, 'venue_custodian_assignments')->withTimestamps();
    }

    public function permitVersions(): HasMany
    {
        return $this->hasMany(EventPermitVersion::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function displayName(): string
    {
        return $this->name.' — '.$this->campus_location;
    }
}
