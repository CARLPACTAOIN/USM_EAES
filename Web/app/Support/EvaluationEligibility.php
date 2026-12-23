<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EvaluationEligibility
{
    public const ALREADY_SUBMITTED = [
        'code' => 'already_submitted',
        'message' => 'You have already submitted an evaluation for this event.',
    ];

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

    /**
     * Events the student attended but has not evaluated, whatever their evaluation window.
     *
     * @return Collection<int, Event>
     */
    public static function unansweredEvents(User $user): Collection
    {
        return Event::visibleTo(null)
            ->whereIn('id', AttendanceRecord::query()->where('student_id', $user->id)->select('event_id'))
            ->whereNotIn('id', Evaluation::query()->where('student_id', $user->id)->select('event_id'))
            ->with(['eventDays.sessions', 'evaluationFormVersion'])
            ->orderByDesc('start_date')
            ->get();
    }

    /**
     * Why this student may not submit an evaluation now, or null when they may.
     * Shared by the portal and the scanner API (walkthrough F-075, F-076).
     *
     * @return array{code: string, message: string}|null
     */
    public static function refusal(Event $event, User $user, ?Carbon $now = null): ?array
    {
        $now ??= now();
        $closesAt = EvaluationWindow::closesAt($event);

        if ($closesAt === null) {
            return ['code' => 'no_schedule', 'message' => 'This event has no schedule, so it cannot be evaluated.'];
        }

        if (! self::attendees($event)->whereKey($user->id)->exists()) {
            return ['code' => 'not_attendee', 'message' => 'Only students whose attendance was recorded can evaluate this event.'];
        }

        if (self::submissions($event)->where('student_id', $user->id)->exists()) {
            return self::ALREADY_SUBMITTED;
        }

        if (! EvaluationWindow::hasOpened($event, $now)) {
            return ['code' => 'not_open', 'message' => 'Evaluation opens when the event ends, on '.EvaluationWindow::opensAt($event)->format('M d, Y g:i A').'.'];
        }

        if ($now->gt($closesAt)) {
            return ['code' => 'closed', 'message' => 'Evaluation window closed. Submissions are no longer accepted for this event.'];
        }

        return null;
    }
}
