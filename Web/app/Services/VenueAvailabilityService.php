<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventDay;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class VenueAvailabilityService
{
    private const CONFIRMED_STATUSES = [
        Event::STATUS_APPROVED,
        Event::STATUS_COMPLETED,
    ];

    private const TENTATIVE_STATUSES = [
        Event::STATUS_SUBMITTED,
        Event::STATUS_UNDER_REVIEW,
    ];

    public function normalizeVenueName(?string $name): string
    {
        return Str::of((string) $name)->squish()->lower()->toString();
    }

    /**
     * @return array{summary: array{used: int, tentative: int, available: int}, venues: list<array<string, mixed>>, disclaimer: string}
     */
    public function availabilityFor(
        ?string $date,
        ?string $startTime = null,
        ?string $endTime = null,
        ?string $search = null,
        string $status = 'all',
        string $source = 'all',
        ?string $exceptEventId = null
    ): array {
        $date = $this->validDate($date);
        if (! $date) {
            return $this->emptyResult();
        }

        $timeWindow = $this->timeWindow($date, $startTime, $endTime);
        $catalogRows = $this->catalogRows();
        $usageRows = $this->usageRows($date, $timeWindow, $exceptEventId);
        $rows = $this->mergeRows($catalogRows, $usageRows);
        $rows = $this->filterRows($rows, $search, $status, $source);

        return [
            'summary' => [
                'used' => $rows->where('status', 'used')->count(),
                'tentative' => $rows->where('status', 'tentative')->count(),
                'available' => $rows->where('status', 'available')->count(),
            ],
            'venues' => $rows->values()->all(),
            'disclaimer' => $this->disclaimer(),
        ];
    }

    public function canViewCustodianSchedule(User $user): bool
    {
        return $user->hasRole('Venue Custodian')
            && $user->adminAssignments()->currentVenueCustodian()->exists();
    }

    /**
     * Recorded usage of the given catalog venues, in date and time order. Matches on venue id, so same-named
     * venues on two campuses stay apart. An event with only a typed venue name counts when that name
     * identifies exactly one catalog venue.
     *
     * @param  Collection<int, Venue>  $venues
     * @return Collection<int, array<string, mixed>>
     */
    public function scheduleForVenues(Collection $venues, Carbon $from, ?Carbon $until = null, ?string $exceptEventId = null): Collection
    {
        $viewer = auth()->user();
        $scope = $viewer ? app(AdminScopeService::class)->forUser($viewer) : null;
        $venuesById = $venues->keyBy('id');
        $typedNames = $this->venueIdsByTypedName();
        $venueIdFor = fn (Event $event): ?string => $event->venue_id
            ?? $typedNames->get($this->normalizeVenueName($event->location_details));

        return EventDay::query()
            ->with(['event.organization', 'event.venue.college', 'event.venue.building'])
            ->whereDate('date', '>=', $from->toDateString())
            ->when($until, fn ($query) => $query->whereDate('date', '<=', $until->toDateString()))
            ->whereHas('event', fn ($query) => $query
                ->when($exceptEventId, fn ($other) => $other->whereKeyNot($exceptEventId))
                ->where('location_type', 'on-campus')
                ->where(fn ($venue) => $venue->whereIn('venue_id', $venues->modelKeys())->orWhereNull('venue_id'))
                ->whereIn('status', array_merge(self::CONFIRMED_STATUSES, self::TENTATIVE_STATUSES)))
            ->orderBy('date')
            ->orderBy('start_time')
            ->get()
            ->filter(fn (EventDay $day): bool => $venuesById->has($venueIdFor($day->event) ?? ''))
            ->toBase()
            ->map(fn (EventDay $day): array => [
                'key' => $day->id,
                'venue_id' => $venueIdFor($day->event),
                'campus_location' => $venuesById->get($venueIdFor($day->event))->campus_location,
                ...$this->usageRow(
                    $day->event,
                    $day,
                    $day->date,
                    $day->event->isInternal() && ! $scope?->canAccessEvent($day->event),
                )['event'],
            ])
            ->values();
    }

    /** @return Collection<string, string> normalized name or display name => id, without ambiguous names */
    private function venueIdsByTypedName(): Collection
    {
        return Venue::with('building')->get(['id', 'name', 'campus_location', 'building_id'])
            ->flatMap(fn (Venue $venue): array => [
                ['name' => $this->normalizeVenueName($venue->name), 'id' => $venue->id],
                ['name' => $this->normalizeVenueName($venue->label()), 'id' => $venue->id],
                ['name' => $this->normalizeVenueName($venue->name.' — '.$venue->campus_location), 'id' => $venue->id],
                ['name' => $this->normalizeVenueName($venue->displayName()), 'id' => $venue->id],
            ])
            ->groupBy('name')
            ->filter(fn (Collection $matches): bool => $matches->pluck('id')->unique()->count() === 1)
            ->map(fn (Collection $matches): string => $matches->first()['id']);
    }

    /**
     * @param  list<array{date?: string, start_time?: string, end_time?: string}>  $eventDays
     * @return array{confirmed: list<array<string, mixed>>, tentative: list<array<string, mixed>>, disclaimer: string}
     */
    public function warningsForVenueSchedule(string $venueName, array $eventDays, ?string $exceptEventId = null, ?string $venueId = null): array
    {
        $normalizedVenueName = $this->normalizeVenueName($venueName);
        $typedNames = $this->venueIdsByTypedName();
        $venueId ??= Str::isUuid($venueName) ? $venueName : $typedNames->get($normalizedVenueName);
        if (! $venueId && $normalizedVenueName === '') {
            return ['confirmed' => [], 'tentative' => [], 'disclaimer' => $this->disclaimer()];
        }

        $confirmed = [];
        $tentative = [];

        foreach ($eventDays as $day) {
            $date = $this->validDate((string) ($day['date'] ?? ''));
            if (! $date) {
                continue;
            }

            $usageRows = $this->usageRows(
                $date,
                $this->timeWindow($date, (string) ($day['start_time'] ?? ''), (string) ($day['end_time'] ?? '')),
                $exceptEventId, $typedNames
            );

            foreach ($usageRows as $row) {
                if ($this->usageKey($row) !== ($venueId ?? 'manual:'.$normalizedVenueName)) {
                    continue;
                }

                foreach ($row['events'] as $event) {
                    if ($event['usage_status'] === 'used') {
                        $confirmed[] = $event;
                    } elseif ($event['usage_status'] === 'tentative') {
                        $tentative[] = $event;
                    }
                }
            }
        }

        return [
            'confirmed' => array_values($confirmed),
            'tentative' => array_values($tentative),
            'disclaimer' => $this->disclaimer(),
        ];
    }

    /**
     * Other recorded events that overlap this event at its catalog venue. A day without hours is compared as a
     * whole day. Null means there is no venue or date to compare yet.
     *
     * @return list<array{key: string, when: string, event: string, status: string}>|null
     */
    public function overlapsFor(Event $event): ?array
    {
        $days = collect(app(EventSessionScheduleService::class)->proposalDays($event))
            ->map(fn (mixed $day): array => [
                'date' => $this->validDate((string) data_get($day, 'date')),
                'start' => (string) data_get($day, 'start_time'),
                'end' => (string) data_get($day, 'end_time'),
            ])
            ->filter(fn (array $day): bool => $day['date'] !== null)
            ->keyBy(fn (array $day): string => $day['date']->toDateString());

        if ($event->location_type !== 'on-campus' || ! $event->venue_id || $days->isEmpty()) {
            return null;
        }

        $venue = Venue::query()->whereKey($event->venue_id)->get();

        return $this->scheduleForVenues($venue, $days->min('date'), $days->max('date'), $event->id)
            ->filter(function (array $entry) use ($days): bool {
                $day = $days->get($entry['date']);

                return $day !== null && $this->windowsOverlap($entry, $this->timeWindow($day['date'], $day['start'], $day['end']));
            })
            ->map(fn (array $entry): array => [
                'key' => $entry['key'],
                'when' => Carbon::parse($entry['date'])->format('D, M j, Y').', '
                    .Carbon::parse($entry['start_time'])->format('g:i A').' to '
                    .Carbon::parse($entry['end_time'])->format('g:i A'),
                'event' => $entry['id']
                    ? $entry['title'].($entry['organization'] ? ' ('.$entry['organization'].')' : '')
                    : 'Event details are private',
                'status' => $entry['usage_status'] === 'used' ? 'Occupied' : 'Tentative, not yet approved',
            ])
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $entry
     * @param  array{start: Carbon, end: Carbon}|null  $window
     */
    private function windowsOverlap(array $entry, ?array $window): bool
    {
        if ($window === null) {
            return true;
        }

        // Approved events already carry their setup and cleanup hour in the buffered times.
        return $entry['buffer_starts_at']?->lt($window['end']) && $entry['buffer_ends_at']?->gt($window['start']);
    }

    public function disclaimer(): string
    {
        return 'System-recorded usage only; confirm reservation with the managing office.';
    }

    /** @return Collection<int, array<string, mixed>> */
    private function catalogRows(): Collection
    {
        return Venue::query()
            ->with(['college', 'building'])
            ->orderBy('name')
            ->get()
            ->map(fn (Venue $venue): array => [
                'venue_id' => $venue->id,
                'building_id' => $venue->building_id,
                'building_name' => $venue->building->name,
                'normalized_name' => $this->normalizeVenueName($venue->label()),
                'name' => $venue->label(),
                'display_name' => $venue->label(),
                'source' => 'catalog',
                'status' => $venue->is_active && $venue->building->is_active ? 'available' : 'retired',
                'is_active' => $venue->is_active && $venue->building->is_active,
                'campus_location' => $venue->campus_location,
                'managing_office' => $venue->managing_office,
                'inquiry_instructions' => $venue->effectiveInquiryInstructions(),
                'college' => $venue->college?->code,
                'events' => [],
            ])
            ->filter(fn (array $row): bool => $row['normalized_name'] !== '')
            ->values();
    }

    private function usageKey(array $row): string
    {
        return $row['venue_id'] ?? 'manual:'.$row['normalized_name'];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function usageRows(Carbon $date, ?array $timeWindow, ?string $exceptEventId, ?Collection $typedNames = null): Collection
    {
        $typedNames ??= $this->venueIdsByTypedName();
        $viewer = auth()->user();
        $scope = $viewer ? app(AdminScopeService::class)->forUser($viewer) : null;

        return Event::query()
            ->with([
                'organization',
                'venue.college', 'venue.building',
                'eventDays' => fn ($query) => $query->whereDate('date', $date->toDateString())->orderBy('day_number'),
            ])
            ->where('location_type', 'on-campus')
            ->when($exceptEventId, fn ($query) => $query->whereKeyNot($exceptEventId))
            ->whereIn('status', array_merge(self::CONFIRMED_STATUSES, self::TENTATIVE_STATUSES))
            ->whereHas('eventDays', fn ($query) => $query->whereDate('date', $date->toDateString()))
            ->orderBy('title')
            ->get()
            ->flatMap(function (Event $event) use ($date, $timeWindow, $scope): array {
                $private = $event->isInternal() && ! $scope?->canAccessEvent($event);

                return $event->eventDays
                    ->filter(fn (EventDay $day): bool => $this->dayOverlaps($day, $date, $timeWindow, $this->usageStatus($event)))
                    ->map(fn (EventDay $day): array => $this->usageRow($event, $day, $date, $private))
                    ->all();
            })
            ->filter(fn (array $row): bool => $row['normalized_name'] !== '')
            ->map(function (array $row) use ($typedNames): array {
                $row['venue_id'] ??= $typedNames->get($row['normalized_name']);

                return $row;
            })
            ->groupBy($this->usageKey(...))
            ->map(function (Collection $group): array {
                $first = $group->first();
                $events = $group->pluck('event')->values()->all();
                $hasConfirmed = collect($events)->contains(fn (array $event): bool => $event['usage_status'] === 'used');

                return [
                    'venue_id' => $first['venue_id'],
                    'normalized_name' => $first['normalized_name'],
                    'name' => $first['name'],
                    'display_name' => $first['display_name'],
                    'source' => $first['source'],
                    'status' => $hasConfirmed ? 'used' : 'tentative',
                    'is_active' => $first['is_active'],
                    'campus_location' => $first['campus_location'],
                    'managing_office' => $first['managing_office'],
                    'inquiry_instructions' => $first['inquiry_instructions'],
                    'college' => $first['college'],
                    'events' => $events,
                ];
            })
            ->values();
    }

    private function usageRow(Event $event, EventDay $day, Carbon $date, bool $private): array
    {
        $venueName = $event->venue?->label() ?: $event->location_details;
        $usageStatus = $this->usageStatus($event);
        $source = $event->venue ? 'catalog' : 'manual';
        $start = $this->dateTime($date, (string) $day->start_time);
        $end = $this->dateTime($date, (string) $day->end_time);
        $bufferStart = $usageStatus === 'used' ? $start?->copy()->subHour() : $start;
        $bufferEnd = $usageStatus === 'used' ? $end?->copy()->addHour() : $end;

        return [
            'venue_id' => $event->venue_id,
            'normalized_name' => $this->normalizeVenueName($venueName),
            'name' => (string) $venueName,
            'display_name' => (string) $venueName,
            'source' => $source,
            'is_active' => ! $event->venue || ($event->venue->is_active && $event->venue->building->is_active),
            'campus_location' => $event->venue?->campus_location,
            'managing_office' => $event->venue?->managing_office ?: $event->venue_confirmation_office,
            'inquiry_instructions' => $event->venue?->effectiveInquiryInstructions(),
            'college' => $event->venue?->college?->code,
            'event' => [
                'id' => $private ? null : $event->id,
                'title' => $private ? 'Used' : $event->title,
                'organization' => $private ? null : ($event->organization?->acronym ?: $event->organization?->name),
                'status' => $private ? 'used' : $event->status,
                'usage_status' => $usageStatus,
                'date' => $date->toDateString(),
                'start_time' => $this->shortTime((string) $day->start_time),
                'end_time' => $this->shortTime((string) $day->end_time),
                'buffer_start_time' => $bufferStart?->format('H:i'),
                'buffer_end_time' => $bufferEnd?->format('H:i'),
                'buffer_starts_at' => $bufferStart,
                'buffer_ends_at' => $bufferEnd,
                'venue_name' => (string) $venueName,
            ],
        ];
    }

    /** @param Collection<int, array<string, mixed>> $catalogRows
     * @param  Collection<int, array<string, mixed>>  $usageRows
     * @return Collection<int, array<string, mixed>>
     */
    private function mergeRows(Collection $catalogRows, Collection $usageRows): Collection
    {
        $usageByKey = $usageRows->keyBy($this->usageKey(...));
        $rows = $catalogRows->map(function (array $catalogRow) use ($usageByKey): array {
            $usageRow = $usageByKey->get($catalogRow['venue_id']);

            if (! $usageRow) {
                return $catalogRow;
            }

            return array_merge($catalogRow, [
                'status' => $usageRow['status'],
                'events' => $usageRow['events'],
            ]);
        });

        $manualRows = $usageRows
            ->whereNull('venue_id')
            ->values();

        return $rows
            ->concat($manualRows)
            ->reject(fn (array $row): bool => $row['status'] === 'retired' && $row['events'] === [])
            ->sortBy([['status', 'desc'], ['name', 'asc']])
            ->values();
    }

    /** @param Collection<int, array<string, mixed>> $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function filterRows(Collection $rows, ?string $search, string $status, string $source): Collection
    {
        $search = $this->normalizeVenueName($search);

        return $rows
            ->when($search !== '', fn (Collection $items) => $items->filter(
                fn (array $row): bool => Str::contains($row['normalized_name'], $search)
                    || Str::contains($this->normalizeVenueName($row['managing_office'] ?? ''), $search)
            ))
            ->when(in_array($status, ['used', 'tentative', 'available'], true), fn (Collection $items) => $items->where('status', $status))
            ->when(in_array($source, ['catalog', 'manual'], true), fn (Collection $items) => $items->where('source', $source))
            ->values();
    }

    private function usageStatus(Event $event): string
    {
        return in_array($event->status, self::CONFIRMED_STATUSES, true) ? 'used' : 'tentative';
    }

    private function dayOverlaps(EventDay $day, Carbon $date, ?array $timeWindow, string $usageStatus): bool
    {
        if ($timeWindow === null) {
            return true;
        }

        $dayStart = $this->dateTime($date, (string) $day->start_time);
        $dayEnd = $this->dateTime($date, (string) $day->end_time);
        if (! $dayStart || ! $dayEnd) {
            return false;
        }

        if ($usageStatus === 'used') {
            $dayStart->subHour();
            $dayEnd->addHour();
        }

        return $dayStart->lt($timeWindow['end']) && $dayEnd->gt($timeWindow['start']);
    }

    /** @return array{start: Carbon, end: Carbon}|null */
    private function timeWindow(Carbon $date, ?string $startTime, ?string $endTime): ?array
    {
        if (blank($startTime) || blank($endTime)) {
            return null;
        }

        $start = $this->dateTime($date, $startTime);
        $end = $this->dateTime($date, $endTime);

        if (! $start || ! $end || $end->lte($start)) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    private function dateTime(Carbon $date, ?string $time): ?Carbon
    {
        $time = $this->shortTime((string) $time);
        if ($time === '') {
            return null;
        }

        try {
            return Carbon::parse($date->toDateString().' '.$time);
        } catch (Throwable) {
            return null;
        }
    }

    private function validDate(?string $date): ?Carbon
    {
        if (blank($date)) {
            return null;
        }

        try {
            return Carbon::parse($date)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function shortTime(string $time): string
    {
        return preg_match('/^\d{2}:\d{2}/', $time) === 1 ? substr($time, 0, 5) : '';
    }

    /** @return array{summary: array{used: int, tentative: int, available: int}, venues: list<array<string, mixed>>, disclaimer: string} */
    private function emptyResult(): array
    {
        return [
            'summary' => ['used' => 0, 'tentative' => 0, 'available' => 0],
            'venues' => [],
            'disclaimer' => $this->disclaimer(),
        ];
    }
}
