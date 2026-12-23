<?php

namespace App\Support;

use App\Models\Event;

/**
 * Evaluation feedback is confidential: no report names an evaluator, and results stay hidden
 * while responses can still arrive or when too few people answered to blend in.
 */
class EvaluationPrivacy
{
    public static function minimum(): int
    {
        return (int) config('services.eaes.evaluation_min_responses', 5);
    }

    /** Why ratings and written answers are hidden for this event, or null when they may be shown. */
    public static function withheldReason(Event $event, int $responses): ?string
    {
        if (! EvaluationWindow::isClosed($event)) {
            $closesAt = EvaluationWindow::closesAt($event);

            return 'Results appear after evaluation closes'.($closesAt ? ' on '.$closesAt->format('M j, Y g:i A') : '').'.';
        }

        return $responses < self::minimum()
            ? 'Results are hidden because fewer than '.self::minimum().' students responded. This protects their privacy.'
            : null;
    }

    /**
     * Whether an average over part of an event's responses may be shown. The remainder is checked
     * too, because a small one could be worked out by subtracting this part from the event's result.
     */
    public static function canShowSlice(int $slice, int $total): bool
    {
        $rest = $total - $slice;

        return $slice >= self::minimum() && ($rest <= 0 || $rest >= self::minimum());
    }
}
