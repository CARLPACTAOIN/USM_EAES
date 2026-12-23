<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\Event;
use App\Support\EvaluationAnswers;
use App\Support\EvaluationEligibility;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EvaluationController extends Controller
{
    /**
     * Submit an event evaluation questionnaire (Student action).
     *
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'event_id' => 'required|uuid|exists:events,id',
            'section_scores' => 'nullable|array',
            'text_answers' => 'nullable|array',
            'open_comment' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $eventId = $request->input('event_id');
        $event = Event::with('evaluationFormVersion')->visibleTo(null)->findOrFail($eventId);
        // Attendance, window, and duplicate checks shared with the portal (walkthrough F-075, F-076);
        // checked before the answers so a closed window is reported as closed.
        $event->load('eventDays');
        if ($refusal = EvaluationEligibility::refusal($event, $user)) {
            return response()->json([
                'success' => false,
                'code' => $refusal['code'],
                'message' => $refusal['message'],
            ], in_array($refusal['code'], ['no_schedule', 'already_submitted'], true) ? 422 : 403);
        }

        $scoreValidator = EvaluationAnswers::validator($request, $event);

        if ($scoreValidator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $scoreValidator->errors(),
            ], 422);
        }

        // 3. Create the optional evaluation.
        $evaluation = Evaluation::createOrFirst([
            'event_id' => $eventId,
            'student_id' => $user->id,
        ], [
            'evaluation_form_version_id' => $event->evaluation_form_version_id,
            ...EvaluationAnswers::collect($request, $event),
            'open_comment' => $request->input('open_comment'),
            'submitted_at' => Carbon::now(),
        ]);

        // Another request from the same student was stored first; keep that one.
        if (! $evaluation->wasRecentlyCreated) {
            return response()->json(['success' => false, ...EvaluationEligibility::ALREADY_SUBMITTED], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Evaluation submitted successfully.',
            'evaluation' => $evaluation,
        ], 201);
    }
}
