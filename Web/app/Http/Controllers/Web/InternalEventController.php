<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\SchoolYear;
use App\Models\Venue;
use App\Services\AdminScopeService;
use App\Services\EventSessionScheduleService;
use App\Services\OrganizerProposalDraftService;
use App\Services\ParticipationScopeService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InternalEventController extends Controller
{
    public function __construct(
        private readonly OrganizerProposalDraftService $organizers,
        private readonly AdminScopeService $admins,
        private readonly EventSessionScheduleService $schedules,
        private readonly ParticipationScopeService $scopes,
    ) {}

    public function edit(Request $request, ?Event $event = null): View|JsonResponse
    {
        $this->authorizeOrganizer($request, $event);
        $event ??= new Event;
        $sessions = $event->exists ? $event->eventDays()->with('sessions')->orderBy('date')->get()
            ->flatMap(fn ($day) => $day->sessions->map(fn ($session) => [
                'date' => $day->date->toDateString(),
                'start_time' => substr($session->start_time, 0, 5),
                'end_time' => substr($session->end_time, 0, 5),
            ]))->all() : [];

        if ($request->expectsJson()) {
            return response()->json(compact('event', 'sessions'));
        }

        return view('dashboard.events.internal-edit', [
            'event' => $event,
            'sessions' => $sessions,
            'venues' => Venue::selectable()->with('building')->orderBy('name')->get(),
        ]);
    }

    public function save(Request $request, ?Event $event = null): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizer($request, $event);
        $editingPublished = $event?->status === Event::STATUS_APPROVED;
        $publish = $editingPublished || $request->input('action') === 'publish';
        $required = $publish ? 'required' : 'nullable';
        $data = $request->validate([
            'action' => ['required', $editingPublished ? 'in:update' : 'in:draft,publish'],
            'approval_mode' => ['missing'],
            'parent_event_id' => ['missing'],
            'participant_scopes' => ['missing'],
            'title' => [$required, 'string', 'max:255'],
            'location_type' => [$required, 'in:on-campus,off-campus,online'],
            'venue_id' => ['bail', 'nullable', 'uuid', Rule::exists('venues', 'id')->where(fn ($query) => $query->whereIn('id', Venue::selectable()->select('id')))],
            'location_details' => [Rule::requiredIf($publish && ($request->input('location_type') !== 'on-campus' || ! $request->filled('venue_id'))), 'nullable', 'string', 'max:255'],
            'sessions' => [$editingPublished ? 'missing' : $required, 'array'],
            'sessions.*' => ['array:date,start_time,end_time'],
            'sessions.*.date' => [$required, 'required_with:sessions.*.start_time,sessions.*.end_time', 'date_format:Y-m-d'],
            'sessions.*.start_time' => [$required, 'required_with:sessions.*.date', 'date_format:H:i'],
            'sessions.*.end_time' => [$required, 'required_with:sessions.*.date', 'date_format:H:i', 'after:sessions.*.start_time'],
            'event_late_cutoff_min' => [$editingPublished ? 'missing' : $required, 'integer', 'between:0,240'],
            'left_early_buffer_min' => [$editingPublished ? 'missing' : $required, 'integer', 'between:0,240'],
            'confirmation' => $publish ? ['accepted'] : ['nullable'],
        ], [
            'confirmation.accepted' => 'Confirm that this activity does not need a Student Activity Permit.',
            'sessions.*.date.*' => 'Enter a date for each session.',
            'sessions.*.start_time.*' => 'Enter a start time for each session.',
            'sessions.*.end_time.after' => 'Each session must end after it starts.',
            'sessions.*.end_time.*' => 'Enter an end time for each session.',
        ], [
            'event_late_cutoff_min' => 'late cutoff',
            'left_early_buffer_min' => 'early departure buffer',
        ]);

        $days = collect($data['sessions'] ?? [])->filter(fn ($row) => filled($row['date'] ?? null))
            ->groupBy('date')->sortKeys()->map(fn ($rows, $date) => [
                'date' => $date,
                'start_time' => $rows->min('start_time'),
                'end_time' => $rows->max('end_time'),
                'sessions' => $rows->sortBy('start_time')->values()->all(),
            ])->values()->all();
        try {
            $days = $this->schedules->normalizeEventDays($days);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['sessions' => $exception->getMessage()]);
        }

        $saved = DB::transaction(function () use ($request, $event, $data, $days, $publish, $editingPublished): Event {
            $actor = $request->user();
            $year = SchoolYear::where('status', SchoolYear::STATUS_ACTIVE)->lockForUpdate()->first();
            if (! $year) {
                throw ValidationException::withMessages(['school_year' => 'An active School Year is required.']);
            }
            $organization = $this->organizers->authorizedOrganization($actor);
            $draft = $event ? Event::lockForUpdate()->findOrFail($event->id) : new Event;
            if ($event) {
                $this->authorizeOrganizer($request, $draft);
                abort_if($draft->status !== $event->status, 409);
            } else {
                $draft->approval_mode = 'internal';
                $draft->organization_id = $organization->id;
                $draft->organization_name_snapshot = $organization->name;
                $draft->department_id = $organization->department_id;
                $draft->school_year_id = $year->id;
                $draft->proponent_user_id = $actor->id;
                $draft->event_domain = 'student_affairs';
            }
            abort_unless($draft->school_year_id === $year->id, 403);
            $draft->fill([
                'title' => $data['title'] ?? null,
                'location_type' => $data['location_type'] ?? null,
                'venue_id' => ($data['location_type'] ?? null) === 'on-campus' ? ($data['venue_id'] ?? null) : null,
                'location_details' => $data['location_details'] ?? null,
            ]);
            // Once published, the attendance workspace owns timing and cutoff edits.
            // Keeping the day and session IDs preserves assignments and offline scans.
            if (! $editingPublished) {
                $draft->fill([
                    'start_date' => $days[0]['date'] ?? null,
                    'end_date' => $days[array_key_last($days)]['date'] ?? null,
                    'event_late_cutoff_min' => $data['event_late_cutoff_min'] ?? null,
                    'left_early_buffer_min' => $data['left_early_buffer_min'] ?? 15,
                    'status' => $publish ? Event::STATUS_APPROVED : Event::STATUS_DRAFT,
                ]);
            }
            if ($publish) {
                if (! $draft->internalMembers()->exists()) {
                    throw ValidationException::withMessages(['members' => 'At least one active member is required for this School Year.']);
                }
                $draft->internal_confirmed_by = $actor->id;
                $draft->internal_confirmed_at = now();
            }
            $draft->save();
            if (! $editingPublished) {
                $this->schedules->replaceEventDays($draft, $days);
            }
            if ($publish) {
                $this->scopes->ensureOrganizerScope($draft);
                AuditLog::create([
                    'target_id' => $draft->id,
                    'admin_id' => $actor->id,
                    'action' => 'internal-event-confirmed',
                    'details' => ['confirmed_at' => $draft->internal_confirmed_at->toIso8601String()],
                ]);
            }

            return $draft;
        });

        return $request->expectsJson()
            ? response()->json(['event' => $saved->load('eventDays.sessions')], $event ? 200 : 201)
            : redirect()->route($publish ? 'dashboard.events.show' : 'dashboard.internal-events.edit', $saved)
                ->with('success', $editingPublished ? 'Event updated.' : ($publish ? 'Event published.' : 'Draft saved.'));
    }

    public function destroy(Request $request, Event $event): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $event): void {
            $draft = Event::lockForUpdate()->findOrFail($event->id);
            $this->authorizeOrganizer($request, $draft);
            abort_unless($draft->status === Event::STATUS_DRAFT, 403);
            $draft->delete();
        });

        return $request->expectsJson() ? response()->json(['success' => true]) : redirect()->route('dashboard.events');
    }

    private function authorizeOrganizer(Request $request, ?Event $event): void
    {
        abort_unless($this->organizers->canCreateInternal($request->user()), 403);
        if ($event) {
            abort_unless($event->isInternal() && in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_APPROVED], true)
                && $this->admins->forUser($request->user())?->canAccessEvent($event), 403);
        }
    }
}
