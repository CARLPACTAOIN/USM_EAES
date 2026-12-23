<?php

namespace App\Support;

use App\Models\Event;

/** Date problems that do not stop a proposal but that the organizer and reviewers should see (final audit M-07, M-08). */
class EventDateWarnings
{
    /** @return list<string> */
    public static function for(Event $event): array
    {
        if (! $event->start_date) {
            return [];
        }

        $warnings = [];
        $end = $event->end_date ?? $event->start_date;
        $year = $event->schoolYear;

        if ($end->lt(today())) {
            $warnings[] = 'This event has already ended ('.$end->format('M j, Y').'), so it can no longer be approved.';
        } elseif ($event->start_date->lte(today())) {
            $warnings[] = 'This event started on '.$event->start_date->format('M j, Y').'. Approving it now needs a reason in the remarks.';
        }

        if ($year?->starts_on && $year->ends_on && ($event->start_date->lt($year->starts_on) || $end->gt($year->ends_on))) {
            $warnings[] = "The dates are outside School Year {$year->label} (".$year->starts_on->format('M j, Y').' to '.$year->ends_on->format('M j, Y').'), but the event will be reported under it. Check the year in the dates.';
        }

        return $warnings;
    }
}
