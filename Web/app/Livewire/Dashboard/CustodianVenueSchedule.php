<?php

namespace App\Livewire\Dashboard;

use App\Models\Venue;
use App\Services\VenueAvailabilityService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class CustodianVenueSchedule extends Component
{
    public const RANGES = [
        'today' => 'Today',
        'week' => 'Next 7 days',
        'month' => 'Next 30 days',
        'all' => 'All upcoming',
    ];

    #[Url]
    public string $range = 'month';

    #[Url]
    public string $venue = '';

    public function clearFilters(): void
    {
        $this->reset(['range', 'venue']);
    }

    public function render(VenueAvailabilityService $availability): View
    {
        // Checked on every Livewire request, so access ends as soon as the assignment does.
        $user = auth()->user();
        abort_unless($user && $availability->canViewCustodianSchedule($user), 403);

        $until = match ($this->range) {
            'today' => today(),
            'week' => today()->addDays(6),
            'all' => null,
            default => today()->addDays(29),
        };

        $venues = Venue::query()->inCustodyOf($user)->with('building')->get()
            ->sortBy(fn (Venue $space) => $space->building->name.' '.$space->campus_location.' '.$space->name, SORT_NATURAL | SORT_FLAG_CASE)->values();
        $today = $availability->scheduleForVenues($venues, today(), today());
        $schedule = $availability->scheduleForVenues(
            $this->venue === '' ? $venues : $venues->where('id', $this->venue)->values(),
            today(),
            $until,
        );

        return view('livewire.dashboard.custodian-venue-schedule', [
            'venues' => $venues,
            'schedule' => $schedule,
            'occupiedToday' => $today->where('usage_status', 'used')->pluck('venue_id')->unique()->count(),
        ]);
    }
}
