<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\RawScan;
use App\Models\User;
use App\Services\AttendanceCorrectionService;
use App\Services\EventAccessGuard;
use App\Services\ParticipationScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceCorrectionController extends Controller
{
    public function __construct(private readonly AttendanceCorrectionService $corrections) {}

    public function index(Request $request, Event $event, EventAccessGuard $access): View
    {
        $scopes = $this->scopes($event, $request->user());
        $studentId = $request->old('student_id');
        $student = Str::isUuid($studentId) ? User::find($studentId) : null;

        return view('dashboard.events.attendance-corrections', [
            'event' => $event,
            'eventUrl' => $access->workspaceUrl($event, $request->user()),
            'scopes' => $scopes,
            'student' => $student,
            'corrections' => RawScan::with(['student', 'corrector', 'participationScope.organization'])
                ->where('event_id', $event->id)
                ->whereIn('event_participation_scope_id', $scopes->pluck('id'))
                ->whereNotNull('correction_reason')
                ->latest()
                ->orderBy('id')
                ->paginate(25),
        ]);
    }

    public function search(Request $request, Event $event, ParticipationScopeService $participationScopes): JsonResponse
    {
        $scope = $this->scope($event, $request->user(), $request->query('scope'));
        $term = $request->query('q');
        $term = is_string($term) ? trim($term) : '';
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = '%'.$term.'%';

        return response()->json($participationScopes->audienceQuery($scope, requireRuntimeApproval: false)
            ->where(fn (Builder $query) => $query->whereLike('users.name', $like)
                ->orWhereLike('users.email', $like)
                ->orWhereLike('users.student_id_number', $like))
            ->orderBy('users.name')
            ->limit(10)
            ->get()
            ->map(fn (User $student): array => $student->only(['id', 'name', 'email']) + ['detail' => $student->student_id_number])
            ->values());
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'scope_id' => ['required', 'uuid'],
            'student_id' => ['required', 'uuid', 'exists:users,id'],
            'scan_type' => ['required', Rule::in(['time_in', 'time_out'])],
            'scanned_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'student_id.required' => 'Choose a student.',
            'scanned_at.*' => 'Enter the date and time.',
            'reason.required' => 'Enter the reason for this correction.',
        ]);

        $student = User::findOrFail($data['student_id']);
        $this->corrections->add(
            $event,
            $this->scope($event, $request->user(), $data['scope_id']),
            $student,
            $request->user(),
            $data['scan_type'],
            Carbon::createFromFormat('Y-m-d\TH:i', $data['scanned_at'], config('app.timezone'))->startOfMinute(),
            $data['reason'],
        );

        return redirect()->route('dashboard.events.attendance-corrections', $event)
            ->with('success', ($data['scan_type'] === 'time_in' ? 'Time-In' : 'Time-Out')." added for {$student->name}.");
    }

    public function destroy(Request $request, Event $event, RawScan $scan): RedirectResponse
    {
        abort_unless($scan->event_id === $event->id && $scan->correction_reason !== null, 404);
        $this->scope($event, $request->user(), $scan->event_participation_scope_id);
        $this->corrections->undo($scan, $request->user());

        return redirect()->route('dashboard.events.attendance-corrections', $event)->with('success', 'Correction removed.');
    }

    /** @return Collection<int, EventParticipationScope> */
    private function scopes(Event $event, User $user): Collection
    {
        $scopes = $this->corrections->scopesFor($event, $user);
        abort_if($scopes->isEmpty(), 403);

        return $scopes;
    }

    private function scope(Event $event, User $user, mixed $scopeId): EventParticipationScope
    {
        return $this->scopes($event, $user)->firstWhere('id', $scopeId) ?? abort(403);
    }
}
