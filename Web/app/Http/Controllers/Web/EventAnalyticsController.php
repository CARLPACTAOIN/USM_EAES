<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventAnalyticsService;
use App\Support\EventReportAccess;
use Illuminate\Http\Request;

class EventAnalyticsController extends Controller
{
    public function __construct(private readonly EventAnalyticsService $analytics) {}

    public function show(Request $request, Event $event)
    {
        $adviserView = EventReportAccess::authorize($event, $request->user());

        $analytics = $this->analytics->summary($event);
        if ($event->isInternal()) {
            return view('dashboard.analytics.internal', compact('event', 'analytics'));
        }

        // Advisers get aggregates only; written answers, always unnamed, stay with officers and OSA.
        $analytics['comments'] = $adviserView ? collect() : $this->analytics->commentsForEvent($event);
        $analytics['text_answers'] = $adviserView ? collect() : $this->analytics->textAnswersForEvent($event);

        return view('dashboard.analytics.event', [
            'event' => $event,
            'adviserView' => $adviserView,
            'analytics' => $analytics,
            'filters' => [
                'scope_id' => $request->query('scope_id'),
                'day_id' => $request->query('day_id'),
                'status' => $request->query('status', 'all'),
                'validation' => $request->query('validation', 'all'),
                'year_level' => $request->query('year_level', ''),
                'q' => $request->query('q', ''),
                'per_page' => (int) $request->query('per_page', 25),
            ],
        ]);
    }

    public function data(Request $request, Event $event)
    {
        EventReportAccess::authorize($event, $request->user());

        return response()->json([
            'success' => true,
            ...$this->analytics->summary($event),
        ]);
    }
}
