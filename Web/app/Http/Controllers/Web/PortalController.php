<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStudentProfileRequest;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Department;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Program;
use App\Models\RawScan;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\StudentProfileService;
use App\Support\EvaluationAnswers;
use App\Support\EvaluationEligibility;
use App\Support\EvaluationWindow;
use App\Support\EventEvaluationForm;
use App\Support\PrivacyNotice;
use App\Support\YearLevels;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PortalController extends Controller
{
    /**
     * Student portal home page.
     */
    public function index(Request $request, StudentProfileService $profiles)
    {
        $user = $request->user();
        $yearToConfirm = $profiles->schoolYearAwaitingConfirmation($user);

        // Profile completion check
        $profileComplete = $profiles->isComplete($user) && ! $yearToConfirm;

        $pendingEvalEvents = $this->evaluationCollections($user)['pendingEvalEvents'];

        // Recent attendance
        $recentAttendance = AttendanceRecord::where('student_id', $user->id)
            ->with('event')
            ->latest()
            ->take(5)
            ->get();

        // Uploaded scans whose attendance is not recorded yet (final audit E-03)
        $processingScans = RawScan::where('student_id', $user->id)
            ->whereNull('processed_at')
            ->whereNull('rejection_reason')
            ->whereHas('event', fn ($query) => $query->whereIn('status', [Event::STATUS_APPROVED, Event::STATUS_COMPLETED]))
            ->with('event')
            ->latest('scanned_at')
            ->take(5)
            ->get()
            ->unique(fn (RawScan $scan) => $scan->event_id.$scan->scan_type);

        return view('portal.index', compact(
            'user', 'profileComplete', 'yearToConfirm', 'pendingEvalEvents', 'recentAttendance', 'processingScans'
        ));
    }

    /**
     * Student evaluations task list.
     */
    public function evaluations(Request $request)
    {
        return view('portal.evaluations', array_merge(
            ['user' => $request->user()],
            $this->evaluationCollections($request->user())
        ));
    }

    /**
     * Show profile form.
     */
    public function profile(Request $request, StudentProfileService $profiles)
    {
        $yearToConfirm = $profiles->schoolYearAwaitingConfirmation($request->user());
        $user = $request->user()->load(['organization', 'college', 'department', 'program.department']);
        $membershipSchoolYear = $yearToConfirm ?? SchoolYear::active();
        $otherMemberships = $membershipSchoolYear
            ? $profiles->otherMemberships($user, $membershipSchoolYear)->with('organization')->get()->sortBy('organization.name')
            : collect();
        $canAddOtherMemberships = $membershipSchoolYear && ! $yearToConfirm && $user->college_id && $user->department_id && $user->program_id;
        $availableOtherOrganizations = $canAddOtherMemberships
            ? $profiles->availableOtherOrganizations($user, $membershipSchoolYear)->orderBy('name')->get()
            : collect();
        $colleges = College::orderBy('name')->get();

        $departmentsByCollege = [];
        Department::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->each(function (Department $department) use (&$departmentsByCollege): void {
                $departmentsByCollege[$department->college_id][] = [
                    'id' => $department->id,
                    'name' => $department->name,
                    'code' => $department->code,
                ];
            });

        $programsByDepartment = [];
        Program::query()
            ->where(fn ($query) => $query->where('status', 'active')->orWhere('id', $user->program_id))
            ->whereNotNull('department_id')
            ->orderBy('name')
            ->get()
            ->each(function (Program $program) use (&$programsByDepartment): void {
                $programsByDepartment[$program->department_id][] = [
                    'id' => $program->id,
                    'name' => $program->name,
                    'code' => $program->code,
                ];
            });

        $orgsByProgram = [];
        Organization::query()
            ->whereIn('type', ['society', 'non_academic_org', 'academic_unit'])
            ->where(function ($query): void {
                $query->where('status', 'active')
                    ->orWhereNull('status');
            })
            ->with('programs:id')
            ->orderBy('name')
            ->get()
            ->each(function (Organization $organization) use (&$orgsByProgram): void {
                foreach ($organization->programs as $program) {
                    if (in_array($organization->type, ['society', 'academic_unit'], true)
                        && $organization->department_id === null) {
                        continue;
                    }

                    $orgsByProgram[$program->id][] = [
                        'id' => $organization->id,
                        'name' => $organization->name,
                        'acronym' => $organization->acronym,
                        'type' => $organization->type,
                    ];
                }
            });

        $yearLevelOptions = YearLevels::options();

        return view('portal.profile', compact(
            'user', 'colleges', 'departmentsByCollege', 'programsByDepartment', 'orgsByProgram', 'yearLevelOptions',
            'yearToConfirm', 'membershipSchoolYear', 'otherMemberships', 'canAddOtherMemberships', 'availableOtherOrganizations'
        ));
    }

    public function acceptPrivacy(Request $request): RedirectResponse
    {
        PrivacyNotice::accept($request->user());

        return redirect()->route('portal')->with('success', 'Thank you. Your agreement is recorded.');
    }

    /**
     * Update student profile (PRD Feature 1.2).
     */
    public function updateProfile(UpdateStudentProfileRequest $request, StudentProfileService $profiles)
    {
        $profiles->update($request->user(), $request->validated());

        return redirect()->route('portal.profile')
            ->with('success', 'Profile updated successfully.');
    }

    public function addOtherOrganization(Request $request, StudentProfileService $profiles): RedirectResponse
    {
        $data = $request->validateWithBag('otherOrganizations', [
            'other_organization_id' => ['required', 'uuid'],
        ], [
            'other_organization_id.required' => 'Choose an organization to add.',
            'other_organization_id.uuid' => 'Choose an organization available to you.',
        ]);

        $profiles->addOtherOrganization($request->user(), $data['other_organization_id']);

        return redirect()->to(route('portal.profile').'#other-organizations')->with('success', 'Organization added.');
    }

    public function removeOtherOrganization(Request $request, StudentProfileService $profiles, string $membership): RedirectResponse
    {
        $profiles->removeOtherOrganization($request->user(), $membership);

        return redirect()->to(route('portal.profile').'#other-organizations')->with('success', 'Organization removed.');
    }

    /**
     * Show evaluation form for a specific event.
     */
    public function evaluation(Request $request, $eventId)
    {
        $user = $request->user();
        $event = Event::with(['eventDays', 'evaluationFormVersion'])->visibleTo(null)->findOrFail($eventId);

        // Check if already submitted
        $existing = Evaluation::where('event_id', $eventId)
            ->where('student_id', $user->id)
            ->first();

        // Check evaluation window
        $windowCloseAt = EvaluationWindow::closesAt($event);
        $windowOpen = EvaluationWindow::isOpen($event);

        // Non-attendees and early visitors see why, not the form (walkthrough F-076, F-077).
        $refusal = $existing ? null : EvaluationEligibility::refusal($event, $user);
        $unavailable = in_array($refusal['code'] ?? null, ['not_attendee', 'not_open', 'no_schedule'], true) ? $refusal : null;

        $categories = EventEvaluationForm::questionMapForEvent($event);

        return view('portal.evaluation', compact(
            'event', 'existing', 'windowOpen', 'windowCloseAt', 'categories', 'unavailable'
        ));
    }

    /**
     * Submit an optional event evaluation.
     */
    public function submitEvaluation(Request $request)
    {
        $user = $request->user();

        $rules = [
            'event_id' => 'required|uuid|exists:events,id',
            'section_scores' => 'nullable|array',
            'text_answers' => 'nullable|array',
            'open_comment' => 'nullable|string|max:2000',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $eventId = $request->input('event_id');
        $event = Event::with(['eventDays', 'evaluationFormVersion'])->visibleTo(null)->findOrFail($eventId);
        // Attendance, window, and duplicate checks shared with the API (walkthrough F-075, F-076);
        // checked before the answers so a closed window is reported as closed.
        if ($refusal = EvaluationEligibility::refusal($event, $user)) {
            abort_if($refusal['code'] === 'not_attendee', 403, $refusal['message']);

            return redirect()->back()->with('error', $refusal['message']);
        }

        $scoreValidator = EvaluationAnswers::validator($request, $event);

        if ($scoreValidator->fails()) {
            return redirect()->back()->withErrors($scoreValidator)->withInput();
        }

        // Create evaluation
        $evaluation = Evaluation::createOrFirst([
            'event_id' => $eventId,
            'student_id' => $user->id,
        ], [
            'evaluation_form_version_id' => $event->evaluation_form_version_id,
            ...EvaluationAnswers::collect($request, $event),
            'open_comment' => $request->input('open_comment'),
            'submitted_at' => Carbon::now(),
        ]);

        // A double click or second tab was stored first; keep that one.
        if (! $evaluation->wasRecentlyCreated) {
            return redirect()->route('portal')->with('error', EvaluationEligibility::ALREADY_SUBMITTED['message']);
        }

        return redirect()->route('portal')
            ->with('success', 'Evaluation submitted successfully.');
    }

    private function evaluationCollections(User $user): array
    {
        $eventsNeedingEvaluation = EvaluationEligibility::unansweredEvents($user);

        $pendingEvalEvents = $eventsNeedingEvaluation
            ->filter(fn (Event $event): bool => EvaluationWindow::isOpen($event))
            ->values();

        $missedEvalEvents = $eventsNeedingEvaluation
            ->filter(fn (Event $event): bool => EvaluationWindow::isClosed($event))
            ->values();

        $submittedEvaluations = Evaluation::where('student_id', $user->id)
            ->with(['event.eventDays'])
            ->orderByDesc('submitted_at')
            ->get();

        return compact('pendingEvalEvents', 'missedEvalEvents', 'submittedEvaluations');
    }
}
