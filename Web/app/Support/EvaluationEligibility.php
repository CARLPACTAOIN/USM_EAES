<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class EvaluationEligibility
{
    /** @return Builder<User> */
    public static function attendees(Event $event): Builder
    {
        return User::query()->whereIn('id', AttendanceRecord::query()
            ->where('event_id', $event->id)
            ->select('student_id'));
    }

    /** @return Builder<Evaluation> */
    public static function submissions(Event $event): Builder
    {
        return Evaluation::query()->where('event_id', $event->id);
    }
}
