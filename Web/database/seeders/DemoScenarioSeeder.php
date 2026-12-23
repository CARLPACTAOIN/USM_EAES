<?php

namespace Database\Seeders;

use App\Models\AdminAssignment;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Department;
use App\Models\EmployeeRosterEntry;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\OfficerChangeRequest;
use App\Models\Organization;
use App\Models\OsaAuthorityOverride;
use App\Models\PendingStudentLink;
use App\Models\Program;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\RawScan;
use App\Models\ScannerSession;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Models\Venue;
use App\Services\AdminAssignmentService;
use App\Services\EventLifecycleService;
use App\Services\EventNotificationService;
use App\Services\EventPermitService;
use App\Services\OfficerRosterService;
use App\Services\OrganizerProposalDraftService;
use App\Services\OsaAuthorityOverrideService;
use App\Services\ParticipantPpaPacketService;
use App\Services\ParticipationScopeService;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use App\Services\ScannerAssignmentService;
use App\Services\ScannerSessionService;
use App\Services\VenueCatalogService;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use Barryvdh\DomPDF\Facade\Pdf;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoScenarioSeeder extends Seeder
{
    public const LOGIN_EMAILS = [
        'Super Admin (OSA)' => 'scenario.osa@usm.edu.ph',
        'USG Admin' => 'scenario.usg@usm.edu.ph',
        'LSG Admin' => 'scenario.lsg@usm.edu.ph',
        'Society Admin / President' => 's.scenario.president@usm.edu.ph',
        'Society Admin / Secretary and LSG Admin' => 's.scenario.secretary@usm.edu.ph',
        'Academic Unit Admin' => 'scenario.academic@usm.edu.ph',
        'Office Event Admin' => 'scenario.office@usm.edu.ph',
        'HR Admin' => 'scenario.hr@usm.edu.ph',
        'Student' => 's.scenario.student@usm.edu.ph',
        'Incomplete-profile Student' => 's.scenario.incomplete@usm.edu.ph',
        'Scanner / Student' => 's.scenario.scanner@usm.edu.ph',
        'Venue Custodian' => 'scenario.custodian@usm.edu.ph',
        'Faculty / Adviser' => 'scenario.adviser@usm.edu.ph',
        'Department Chairperson' => 'scenario.chair@usm.edu.ph',
        'College Dean' => 'scenario.dean@usm.edu.ph',
        'Chief Security' => 'scenario.security@usm.edu.ph',
        'Acting Department Chairperson' => 'scenario.acting.chair@usm.edu.ph',
        'LSG Admin / President' => 's.scenario.lsg@usm.edu.ph',
        'LSG Admin / Secretary' => 's.scenario.lsg.secretary@usm.edu.ph',
        'Walkthrough scanner (owner)' => 's.cjhpactao-in@usm.edu.ph',
    ];

    private const COLLEGE_CODE = 'CDS-DEMO';

    private const EVENT_PREFIX = 'Eventia Demo | ';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo scenarios may only be seeded in local or testing.');
        }

        $created = DB::transaction(function (): bool {
            if (College::where('code', self::COLLEGE_CODE)->exists()) {
                return false;
            }

            $this->callWith(RolePermissionSeeder::class, ['additive' => true]);
            $year = SchoolYear::active() ?? $this->createSchoolYear();
            SchoolYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            if (College::where('code', self::COLLEGE_CODE)->exists()) {
                return false;
            }

            $this->seedScenarios($year);

            return true;
        });

        $this->enrollBaselineStudents(SchoolYear::active());

        $this->command?->info($created ? 'Eventia demo scenarios created.' : 'Eventia demo scenarios already exist.');
    }

    /**
     * Baseline demo students carry only a profile organization. Organization analytics count
     * active memberships of the school year, so without one their attendance reads as zero.
     */
    private function enrollBaselineStudents(?SchoolYear $year): void
    {
        if (! $year) {
            return;
        }

        User::role('Student')
            ->with('organization')
            ->whereNotNull(['organization_id', 'program_id', 'student_id_number'])
            ->whereDoesntHave('organizationMemberships', fn ($query) => $query->where('school_year_id', $year->id))
            ->each(fn (User $student) => $student->organizationMemberships()->create([
                'organization_id' => $student->organization_id,
                'college_id' => $student->organization->college_id,
                'department_id' => $student->organization->department_id,
                'program_id' => $student->program_id,
                'school_year_id' => $year->id,
                'year_level' => $student->year_level,
                'membership_type' => 'primary_academic',
                'status' => 'active',
                'verified_at' => now(),
            ]));
    }

    private function createSchoolYear(): SchoolYear
    {
        $start = today()->month >= 7 ? today()->year : today()->year - 1;

        return SchoolYear::create([
            'label' => $start.'-'.($start + 1),
            'starts_on' => $start.'-07-01',
            'ends_on' => ($start + 1).'-06-30',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
    }

    private function seedScenarios(SchoolYear $year): void
    {
        $university = University::firstOrCreate(['domain' => 'usm.edu.ph'], ['name' => 'University of Southern Mindanao']);
        $college = College::create([
            'code' => self::COLLEGE_CODE,
            'name' => 'College of Digital Studies (Demo)',
            'university_id' => $university->id,
        ]);
        $department = Department::create([
            'college_id' => $college->id,
            'code' => 'CIVTECH-DEMO',
            'name' => 'Department of Civic Technology',
            'status' => 'active',
        ]);
        $program = Program::create([
            'department_id' => $department->id,
            'code' => 'BSCTD',
            'name' => 'BS Civic Technology',
        ]);

        $society = $this->organization('Civic Technology Students Society (Demo)', 'CTSS-DEMO', 'society', $department);
        $society->programs()->attach($program);
        $usg = $this->organization('University Student Government (Demo)', 'USG-DEMO', 'usg');
        $lsg = $this->organization('Digital Studies Local Student Government (Demo)', 'CDS-LSG-DEMO', 'lsg', $department);
        $academic = $this->organization('Civic Technology Academic Unit (Demo)', 'CTAU-DEMO', 'academic_unit', $department);
        $office = $this->organization('Community Extension Services (Demo)', 'CES-DEMO', 'administrative_office', $department);
        $hr = $this->organization('Human Resource Management Office (Demo)', 'HRMO-DEMO', 'hr_unit');
        $visitors = $this->organization('Campus Volunteer Corps (Demo)', 'CVC-DEMO', 'non_academic_org', $department);

        $osa = $this->account('Super Admin (OSA)', 'Maribel de la Cruz');
        $adviser = $this->account('Faculty / Adviser', 'Lourdes Villanueva', 'Faculty', $society);
        $chair = $this->account('Department Chairperson', 'Ramon Mendoza', 'Faculty', $academic);
        $dean = $this->account('College Dean', 'Ma. Elena Santos', 'Faculty', $academic);
        $security = $this->account('Chief Security', 'Ernesto Reyes', 'Chief Security');
        $custodian = $this->account('Venue Custodian', 'Teresita Ramos');
        $president = $this->student('Society Admin / President', 'Janelle Dizon', 'PRES', '26-90200', $society, $program, $year);
        $secretary = $this->student('Society Admin / Secretary and LSG Admin', 'Paolo Aquino', 'SEC', '26-90201', $society, $program, $year);
        $student = $this->student('Student', 'Mikaela Bautista', 'STU', '26-90202', $society, $program, $year);
        $scanner = $this->student('Scanner / Student', 'Nico Tolentino', 'SCAN', '26-90203', $society, $program, $year);
        $scanner->assignRole('Scanner');
        $this->account('Incomplete-profile Student', 'Carmela Flores', 'Student');

        app(AdminAssignmentService::class)->createAssignment(
            $osa, AdminAssignmentService::OSA_ROLE, null, null, AdminAssignment::YEAR_UNASSIGNED,
            null, null, AdminAssignmentService::OSA_ROLE, $osa, isPrimaryAdmin: false,
        );
        $this->assignment($this->account('USG Admin', 'Gabriel Navarro'), 'USG Admin', $year, $osa, $usg);
        $this->assignment($this->account('LSG Admin', 'Isabel Garcia'), 'LSG Admin', $year, $osa, $lsg);
        $this->assignment($this->account('Academic Unit Admin', 'Janine Cruz'), 'Academic Unit Admin', $year, $osa, $academic);
        $officeAdmin = $this->account('Office Event Admin', 'Rizalyn Rivera');
        $this->assignment($officeAdmin, 'Office Event Admin', $year, $osa, $office);
        $hrAdmin = $this->account('HR Admin', 'Liza Manalo');
        $this->assignment($hrAdmin, 'HR Admin', $year, $osa, $hr);
        $custodianAssignment = $this->assignment($custodian, 'Venue Custodian', $year, $osa);

        $appointments = app(AdminAssignmentService::class);
        foreach ([
            [$adviser, 'Organization Adviser', $society],
            [$chair, 'Department Chairperson', $department],
            [$dean, 'College Dean', College::findOrFail($dean->college_id)],
            [$security, 'Chief Security', null],
        ] as [$user, $role, $scope]) {
            $appointments->appointInstitutional($user, $role, $year, $scope, $osa);
        }

        $rosters = app(OfficerRosterService::class);
        // The President already held office during the historical camp.
        $roster = Carbon::withTestNow(now()->subDays(13), fn () => $rosters->submit($society, $year, [
            'attestation_text' => 'The elected officers were confirmed during the general assembly at USM Kabacan.',
            'officers' => [
                ['user_id' => $president->id, 'position_key' => 'president'],
                ['user_id' => $secretary->id, 'position_key' => 'secretary'],
                ['user_id' => $adviser->id, 'position_key' => 'adviser'],
            ],
        ], $osa));
        Carbon::withTestNow(now()->subDays(13), fn () => $rosters->verifyRoster($roster, $adviser, 'Election results and current enrollment verified.'));
        $rosters->createChangeRequest($society, [
            'old_officer_id' => $roster->officers()->where('position_key', 'secretary')->sole()->id,
            'request_type' => OfficerChangeRequest::TYPE_REPLACEMENT,
            'new_user_id' => $student->id,
            'reason' => 'The incoming secretary will take over after the current officer begins their internship.',
        ], $president->fresh());

        $venues = collect([
            'Mabini Student Activity Hall', 'Kadayawan Conference Room', 'Tamarind Lecture Theatre',
            'Bayanihan Covered Court', 'Pahimakas Learning Commons', 'Mindanao Extension Pavilion',
        ])->map(function (string $name) use ($college, $custodianAssignment, $osa): Venue {
            $catalog = app(VenueCatalogService::class);
            $data = [
                'name' => $name.' (Demo)',
                'campus_location' => 'USM Kabacan Main Campus',
                'college_id' => $college->id,
                'managing_office' => 'Campus Facilities Management Office',
                'inquiry_instructions' => 'Coordinate room availability and setup with the campus facilities desk.',
            ];
            $building = $catalog->createBuilding($osa, $data, [$custodianAssignment->id]);

            return $catalog->createSpace($building, $osa, $data);
        });

        $this->templates($college);
        $drafts = app(OrganizerProposalDraftService::class);
        $drafts->start($president->fresh());
        $this->proposal($president, $venues[0], 'Barangay Mapping Clinic (near submission)', now()->addWeeks(2), draft: true);

        $reviewScenarios = [
            'Youth Researchers Colloquium' => 'organization_head',
            'Digital Literacy Roadshow' => 'adviser',
            'Student Project Showcase' => 'dept_chair',
            'Mindanao Innovation Forum' => 'college_dean',
            'Campus Preparedness Orientation' => 'chief_security',
            'Data Privacy Workshop' => 'venue_custodian',
            'Community Partners Assembly' => 'osa',
        ];

        foreach ($reviewScenarios as $index => $role) {
            $event = $this->proposal($role === 'organization_head' ? $secretary : $president, $venues[0], $index, now()->addWeeks(3));
            $this->advance($event, $role);
        }

        // A second authority makes the Secretary's organization context ambiguous, so grant it after they submit.
        app(OsaAuthorityOverrideService::class)->execute([
            'action' => OsaAuthorityOverride::ACTION_GRANT,
            'target_user_id' => $secretary->id,
            'role_name' => 'LSG Admin',
            'organization_id' => $lsg->id,
            'college_id' => $college->id,
            'school_year_id' => $year->id,
            'academic_year' => $year->label,
            'position_title' => 'Acting LSG Records Officer',
            'is_primary_admin' => false,
            'reason' => 'Temporary LSG records coverage while the elected officer is on field placement.',
            'expires_at' => $year->ends_on->copy()->endOfDay(),
        ], $osa);

        $revision = $this->proposal($president, $venues[0], 'Digital Access Outreach (revision requested)', now()->addWeeks(4));
        $task = $this->advance($revision, 'adviser');
        $this->decide($task, 'revision_requested', 'Identify the barangays and expected student beneficiaries.', 'beneficiaries');
        $rejected = $this->proposal($president, $venues[0], 'Intercampus Robotics Expo (rejected)', now()->addWeeks(4));
        $this->decide($this->advance($rejected, 'adviser'), 'rejected', 'The proposed format duplicates an existing approved activity.');

        $scheduled = $this->proposal($president, $venues[1], 'Student Leaders Planning Summit', now()->addDays(12));
        $this->advance($scheduled);
        $active = $this->proposal($president, $venues[2], 'Digital Citizenship Help Desk', now(), start: '00:00', end: '23:59');
        $this->advance($active);
        $openAt = now()->subHour();
        $open = $this->proposal($president, $venues[3], 'Peer Mentoring Orientation (evaluation open)', $openAt,
            start: $openAt->copy()->subHour()->isSameDay($openAt) ? $openAt->copy()->subHour()->format('H:i') : '00:00',
            end: $openAt->format('H:i'));
        $this->advance($open);
        $closed = $this->proposal($president, $venues[4], 'Extension Volunteer Briefing (evaluation closed)', now()->subDays(4));
        $this->advance($closed);
        $completed = $this->proposal($president, $venues[5], 'Mindanao Civic Technology Camp', now()->subDays(12), days: 3);
        $this->advance($completed);

        $this->attendanceScenarios($year, $program, $society, $visitors, $president, $student, $scanner, $scheduled, $active, $open, $closed, $completed);
        $this->participantScenarios($officeAdmin, $osa, $department, $venues[0]);
        $this->hrEvent($hr, $hrAdmin, $adviser, $year, $venues[1]);

        $notifications = app(EventNotificationService::class);
        $notifications->notifyUser($student, 'demo:evaluation-closed', [
            'title' => 'Volunteer briefing evaluation closed',
            'message' => 'Thank you for helping with the campus extension briefing.',
            'event_id' => $closed->id,
            'link' => route('portal.evaluation', $closed),
        ]);
        DB::afterCommit(fn () => $student->notifications()
            ->where('data->notification_key', 'demo:evaluation-closed')
            ->firstOrFail()
            ->markAsRead());
        $notifications->notifyUser($student, 'demo:evaluation-open', [
            'title' => 'Peer Mentoring Orientation feedback is open',
            'message' => 'Share your feedback on the Student Portal.',
            'event_id' => $open->id,
            'link' => route('portal.evaluation', $open),
        ]);
    }

    private function organization(string $name, string $acronym, string $type, ?Department $department = null): Organization
    {
        return Organization::create([
            'name' => $name,
            'acronym' => $acronym,
            'type' => $type,
            'college_id' => $department?->college_id,
            'department_id' => $department?->id,
            'status' => 'active',
        ]);
    }

    private function account(string $label, string $name, ?string $role = null, ?Organization $organization = null): User
    {
        $user = User::create([
            'email' => self::LOGIN_EMAILS[$label] ?? $label,
            'name' => $name,
            'user_type' => $role === 'Student' ? 'student' : 'faculty_or_staff',
            'organization_id' => $organization?->id,
            'college_id' => $organization?->college_id,
            'department_id' => $organization?->department_id,
        ]);
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function student(string $email, string $name, string $number, string $studentId, Organization $organization, Program $program, SchoolYear $year, string $level = '2nd_year'): User
    {
        $student = $this->account($email, $name, 'Student', $organization);
        $student->update([
            'student_id_number' => $studentId,
            'qr_code_value' => 'DEMO-CT-'.$number,
            'program_id' => $program->id,
            'program_code' => $program->code,
            'year_level' => $level,
        ]);
        $student->organizationMemberships()->create([
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'department_id' => $organization->department_id,
            'program_id' => $program->id,
            'school_year_id' => $year->id,
            'year_level' => $level,
            'membership_type' => 'primary_academic',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        return $student;
    }

    private function assignment(User $user, string $role, SchoolYear $year, User $osa, ?Organization $organization = null): AdminAssignment
    {
        return app(AdminAssignmentService::class)->createAssignment(
            $user, $role, $organization, $organization?->resolvedCollege(), $year->label,
            $year->starts_on->toDateString(), $year->ends_on->toDateString(), $role, $osa,
            isPrimaryAdmin: ! in_array($role, ['Academic Unit Admin', 'LSG Admin'], true),
            department: $organization?->department,
        );
    }

    private function proposal(User $actor, Venue $venue, string $name, Carbon $date, int $days = 1, bool $draft = false, string $start = '08:00', string $end = '17:00'): Event
    {
        $drafts = app(OrganizerProposalDraftService::class);
        $actor = $actor->fresh();
        $event = $drafts->start($actor);
        $title = self::EVENT_PREFIX.$name;
        $schedule = collect(range(0, $days - 1))->map(fn (int $day): array => [
            'date' => $date->copy()->addDays($day)->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'sessions' => [['name' => $name, 'start_time' => $start, 'end_time' => $end, 'required_for_attendance' => true]],
        ]);
        $event = $drafts->save($event, $actor, [
            'title' => $title,
            'proposal_category' => 'activity',
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'start_date' => $schedule->first()['date'],
            'end_date' => $schedule->last()['date'],
            'event_days' => $schedule->all(),
            'evaluation_questions' => EvaluationQuestions::defaultSchema(),
            'canonical_packet' => [
                'proponent_position' => $actor->hasRole('Society Admin') ? 'President' : 'Extension Coordinator',
                'proponent_contact_number' => '09171234567',
                'implementing_office' => $event->organization->name,
                'source_of_fund' => 'Student activity and extension funds',
                'budget_cost' => 4800,
                'rationale' => 'Support experiential learning and collaboration with the Kabacan community.',
                'general_objective' => 'Build practical civic technology skills through guided group work.',
                'specific_objectives' => ['Practice a digital workflow', 'Present a team output'],
                'methodology' => 'Faculty demonstrations followed by small-group exercises and open feedback.',
                'program_activities' => $schedule->map(fn (array $day): array => [
                    'date' => $day['date'],
                    'session_start' => $day['start_time'],
                    'session_end' => $day['end_time'],
                    'session_name' => $name,
                    'start_time' => $day['start_time'],
                    'end_time' => $day['end_time'],
                    'time' => $day['start_time'].'–'.$day['end_time'],
                    'activity' => $name,
                    'person_in_charge' => $actor->name,
                ])->all(),
                'expected_output' => 'Team presentations and a short post-activity report.',
                'beneficiaries' => $draft ? null : 'USM students and invited community volunteers.',
                'budget_breakdown' => [['item' => 'Workshop kits and printing', 'amount' => 4800]],
            ],
        ]);

        foreach ($schedule as $index => $day) {
            $event->eventDays()->firstOrCreate(['day_number' => $index + 1], collect($day)->except('sessions')->all());
        }

        if ($draft) {
            return $event;
        }

        // Submission requires a future start, so past and same-day fixtures are submitted
        // with future dates and moved back to their real dates before any decision or permit.
        $shiftDays = $date->copy()->startOfDay()->isAfter(now()->startOfDay())
            ? 0
            : (int) $date->copy()->startOfDay()->diffInDays(now()->addDay()->startOfDay());
        if ($shiftDays > 0) {
            $this->shiftProposalDates($event, $shiftDays);
        }
        $event = app(EventPermitService::class)->submit($event->fresh(), $actor);
        if ($shiftDays > 0) {
            $this->shiftProposalDates($event, -$shiftDays);
            $event = $event->fresh();
        }
        $this->routeDemoTasks($event->workflowRun()->sole());

        return $event;
    }

    /** Move a fixture proposal's dates by whole days across the event, its days, and its packet. */
    private function shiftProposalDates(Event $event, int $days): void
    {
        $shift = fn (mixed $date): ?string => $date ? Carbon::parse($date)->addDays($days)->toDateString() : null;

        $event->eventDays()->get()->each(fn ($day) => $day->update(['date' => $shift($day->date)]));
        $demographics = $event->target_demographics ?? [];
        if (is_array($demographics['event_days'] ?? null)) {
            $demographics['event_days'] = collect($demographics['event_days'])
                ->map(fn (array $day): array => ['date' => $shift($day['date'] ?? null)] + $day)->all();
        }
        $event->update([
            'start_date' => $shift($event->start_date),
            'end_date' => $shift($event->end_date),
            'target_demographics' => $demographics,
        ]);

        $packet = $event->canonicalPpaPacket()->first();
        $packet?->update([
            'start_date' => $shift($packet->start_date),
            'end_date' => $shift($packet->end_date),
            'program_activities' => collect($packet->program_activities ?? [])
                ->map(fn (array $item): array => ['date' => $shift($item['date'] ?? null)] + $item)->all(),
        ]);
    }

    private function routeDemoTasks(ProposalWorkflowRun $run): void
    {
        $osa = User::where('email', self::LOGIN_EMAILS['Super Admin (OSA)'])->sole();
        $security = User::where('email', self::LOGIN_EMAILS['Chief Security'])->sole();
        foreach ($run->tasks()->whereIn('assigned_role', ['osa', 'chief_security'])->get() as $task) {
            $replacement = $task->assigned_role === 'osa' ? $osa : $security;
            if ($task->assigned_user_id !== $replacement->id) {
                app(ProposalWorkflowTaskService::class)->reassign(
                    $task, $replacement, $osa, 'Route the fixture to the designated Eventia demo approver.'
                );
            }
        }
    }

    private function advance(Event $event, ?string $stopAt = null): ?ProposalWorkflowTask
    {
        $run = $event->workflowRun()->firstOrFail();
        while ($task = $run->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->first()) {
            if ($task->assigned_role === $stopAt) {
                return $task;
            }
            $this->decide($task, ProposalWorkflowTask::DECISION_APPROVED);
        }

        if ($stopAt !== null || ! $event->fresh()->currentPermitVersion()->exists()) {
            throw new RuntimeException('Incomplete demo organizer workflow for '.$event->title);
        }

        return null;
    }

    private function decide(ProposalWorkflowTask $task, string $decision, ?string $remarks = null, ?string $section = null): void
    {
        $targets = $section === null ? [] : [['type' => 'packet_section', 'key' => $section]];
        $workflow = app(ProposalWorkflowTaskService::class);
        if (! $workflow->userCanViewTask($task->assignedUser, $task)) {
            throw new RuntimeException('Ineligible demo workflow assignee for '.$task->assigned_role.' ('.$task->assignedUser->email.').');
        }
        // Demo events that already took place were approved the day before, as real ones must be.
        $start = $task->workflowRun->event->start_date;
        $decidedAt = $start->lte(today()) ? $start->copy()->subDay()->setTime(9, 0) : now();
        Carbon::withTestNow($decidedAt, fn () => $workflow->decide($task, $task->assignedUser, $decision, $remarks, $targets));
    }

    private function templates(College $college): void
    {
        $source = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $steps = $source->steps()->with('prerequisiteSteps')->orderBy('display_order')->get()->keyBy('step_key');
        $society = ProposalProcessTemplate::create(['name' => 'Eventia Demo Society Workflow', 'status' => 'active']);
        $version = $society->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $copies = [];
        foreach ($steps as $key => $original) {
            $copy = $original->replicate()->withoutRelations();
            $copy->template_version_id = $version->id;
            $copy->save();
            $copies[$key] = $copy;
        }
        foreach ($steps as $key => $original) {
            foreach ($original->prerequisiteSteps as $prerequisite) {
                $this->dependency($copies[$key], $copies[$prerequisite->step_key]);
            }
        }
        $this->publish($version, ['college_id' => $college->id, 'organization_type' => 'society']);
        $society->versions()->create(['version_number' => 2, 'status' => 'draft']);

        $office = ProposalProcessTemplate::create(['name' => 'Eventia Demo Extension Workflow', 'status' => 'active']);
        $officeVersion = $office->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $previous = null;
        foreach ($steps->whereIn('condition_config.assigned_role', ['organization_head', 'chief_security', 'venue_custodian', 'osa']) as $original) {
            $step = $original->replicate()->fill(['template_version_id' => $officeVersion->id]);
            $step->save();
            if ($previous) {
                $this->dependency($step, $previous);
            }
            $previous = $step;
        }
        $this->publish($officeVersion, ['college_id' => $college->id, 'organization_type' => 'administrative_office']);

        $participant = ProposalProcessTemplate::create(['name' => 'Eventia Demo Participant Workflow', 'status' => 'active']);
        $participantVersion = $participant->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $intake = $this->workflowStep($participantVersion, 'osa', 'Participant packet intake', 1, 'university');
        $final = $this->workflowStep($participantVersion, 'osa', 'Participant decision', 2, 'university', $intake);
        $final->update(['is_gate' => true]);
        $this->publish($participantVersion, ['college_id' => $college->id, 'organizer_role' => 'participant']);
    }

    private function workflowStep(ProposalProcessTemplateVersion $version, string $role, string $title, int $order, string $scope, ?ProposalProcessStep $previous = null): ProposalProcessStep
    {
        $step = $version->steps()->create([
            'step_key' => str($title)->slug('_')->toString(),
            'title' => $title,
            'step_type' => ProposalProcessStep::TYPE_APPROVAL,
            'phase' => 'endorsement',
            'display_order' => $order,
            'is_required' => true,
            'condition_config' => ['assigned_role' => $role, 'assigned_scope' => $scope],
        ]);
        if ($previous) {
            $this->dependency($step, $previous);
        }

        return $step;
    }

    private function dependency(ProposalProcessStep $step, ProposalProcessStep $previous): void
    {
        ProposalProcessStepDependency::create(['step_id' => $step->id, 'prerequisite_step_id' => $previous->id]);
    }

    private function publish(ProposalProcessTemplateVersion $version, array $rule): void
    {
        ProposalTemplateApplicabilityRule::create($rule + [
            'template_version_id' => $version->id,
            'priority' => 1000,
            'organizer_role' => 'organizer',
        ]);
        $version->update(['status' => 'published', 'published_at' => now()]);
    }

    private function attendanceScenarios(SchoolYear $year, Program $program, Organization $society, Organization $visitors, User $president, User $student, User $scanner, Event $scheduled, Event $active, Event $open, Event $closed, Event $completed): void
    {
        $faker = Faker::create('en_PH');
        $faker->seed(20261130);
        $familyNames = ['Abad', 'Aguilar', 'Bacani', 'Balagtas', 'Cabrera', 'Castañeda', 'de Guzman', 'Espinosa', 'Flores', 'Lacsamana', 'Macaraeg', 'Manansala', 'Sarmiento', 'Soriano'];
        $givenNames = ['Althea', 'Angelica', 'Bianca', 'Camille', 'Carlo', 'Diego', 'Elijah', 'Francis', 'Iñigo', 'Leandro', 'Marielle', 'Miguel', 'Nina', 'Rafael', 'Sofia', 'Ysabel'];

        $members = collect(range(1, 78))->map(fn (int $number) => $this->student(
            sprintf('s.scenario.civic%03d@usm.edu.ph', $number),
            $faker->randomElement($givenNames).' '.$faker->randomElement($familyNames),
            (string) $number,
            sprintf('26-%05d', 90300 + $number),
            $society,
            $program,
            $year,
            $faker->randomElement(['1st_year', '2nd_year', '3rd_year', '4th_year']),
        ));
        $walkIns = collect(range(1, 3))->map(fn (int $number) => $this->student(
            "s.scenario.guest{$number}@usm.edu.ph",
            $faker->randomElement($givenNames).' '.$faker->randomElement($familyNames),
            'GUEST-'.$number,
            sprintf('26-%05d', 90400 + $number),
            $visitors,
            $program,
            $year,
        ));

        $president = $president->fresh();
        $assignments = app(ScannerAssignmentService::class);
        $sessions = app(ScannerSessionService::class);
        $assignments->assign($scheduled->fresh(), $scanner, $president, 'Registration desk');
        $active = $active->fresh();
        $activeAssignment = $assignments->assign($active, $scanner, $president, 'Help desk scanner');
        [$activeSession] = $sessions->createSession($active, $scanner, $president, 'Help desk tablet', false, $activeAssignment);
        $activeSession->update(['last_seen_at' => now(), 'activated_at' => now(), 'device_fingerprint_hash' => hash('sha256', 'eventia-demo-help-desk')]);

        $completed = $completed->fresh();
        [$historicalSession] = Carbon::withTestNow($completed->start_date->copy()->setTime(7, 30), function () use ($assignments, $sessions, $completed, $scanner, $president): array {
            $assignment = $assignments->assign($completed, $scanner, $president, 'Camp registration');

            return $sessions->createSession($completed, $scanner, $president, 'Camp registration tablet', false, $assignment);
        });
        $historicalSession->update([
            'status' => ScannerSession::STATUS_EXPIRED,
            'activated_at' => $completed->start_date->copy()->setTime(7, 45),
            'last_seen_at' => $completed->end_date->copy()->setTime(17, 10),
            'device_fingerprint_hash' => hash('sha256', 'eventia-demo-camp'),
        ]);

        $campAttendees = collect([$student, $scanner])->concat($members->take(63))->concat($walkIns)->values();
        foreach ($completed->eventDays()->orderBy('day_number')->get() as $day) {
            foreach ($campAttendees as $index => $attendee) {
                if ($day->day_number === 1 || $index % 11 !== $day->day_number) {
                    $this->recordAttendance($day, $attendee, $index % 4 === 1 ? 22 : 3, $index % 7 === 3, $historicalSession);
                }
            }
        }
        $campAttendees->take(38)->concat($walkIns)->each(fn (User $attendee) => $this->evaluate($completed, $attendee));
        $this->recordAttendance($open->eventDays()->sole(), $student);
        $this->recordAttendance($closed->eventDays()->sole(), $student);
        $this->qrLinks($active->eventDays()->sole(), $activeSession, $president, $members->last());

        $lifecycle = app(EventLifecycleService::class);
        foreach ([$active, $open, $completed] as $event) {
            $lifecycle->update($event->fresh());
        }
        $closed->update(['lifecycle_phase' => EventLifecycleService::PHASE_EVALUATION_CLOSED, 'evaluation_open' => false]);
    }

    private function recordAttendance(EventDay $day, User $student, int $offset = 0, bool $partial = false, ?ScannerSession $session = null): void
    {
        $scope = $day->event->participationScopes()->where('participation_role', EventParticipationScope::ROLE_ORGANIZER)->sole();
        $timeIn = Carbon::parse($day->date->toDateString().' '.$day->start_time)->addMinutes($offset);
        $timeOut = $partial ? null : Carbon::parse($day->date->toDateString().' '.$day->end_time);
        $identity = [
            'event_id' => $day->event_id,
            'event_day_id' => $day->id,
            'event_participation_scope_id' => $scope->id,
            'student_id' => $student->id,
        ];
        AttendanceRecord::create($identity + [
            'time_in' => $timeIn,
            'time_out' => $timeOut,
            'society_status' => $offset > 15 ? 'late' : 'present_on_time',
            'competition_status' => 'present_on_time',
            'completion_status' => $partial ? 'partial' : 'complete',
        ]);

        foreach (array_filter(['time_in' => $timeIn, 'time_out' => $timeOut]) as $type => $at) {
            RawScan::create($identity + [
                'scanner_session_id' => $session?->id,
                'scanner_user_id' => $session?->scanner_user_id,
                'captured_by_organization_id' => $scope->organization_id,
                'qr_code_value' => $student->qr_code_value,
                'scan_type' => $type,
                'scanned_at' => $at,
                'server_received_at' => $at,
                'processed_at' => $at,
                'device_id' => 'eventia-demo-registration',
                'dedup_key' => hash('sha256', "{$day->id}:{$student->id}:{$type}"),
            ]);
        }
    }

    private function evaluate(Event $event, User $student): void
    {
        $event->loadMissing('evaluationFormVersion');
        Evaluation::create([
            'event_id' => $event->id,
            'student_id' => $student->id,
            'evaluation_form_version_id' => $event->evaluation_form_version_id,
            'section_scores' => array_fill_keys(array_keys(EventEvaluationForm::questionMapForEvent($event)), 4),
            'open_comment' => 'Malinaw ang discussions. More time for hands-on exercises would be helpful.',
            'submitted_at' => $event->end_date->copy()->setTime(19, 0),
        ]);
    }

    private function qrLinks(EventDay $day, ScannerSession $session, User $president, User $resolvedUser): void
    {
        foreach (['pending', 'flagged', 'resolved'] as $status) {
            $resolved = $status === 'resolved';
            $qr = 'EVENTIA-DEMO-ALT-'.strtoupper($status);
            $scan = RawScan::create([
                'event_id' => $day->event_id,
                'event_day_id' => $day->id,
                'event_participation_scope_id' => $session->event_participation_scope_id,
                'scanner_user_id' => $session->scanner_user_id,
                'scanner_session_id' => $session->id,
                'student_id' => $resolved ? $resolvedUser->id : null,
                'qr_code_value' => $qr,
                'scan_type' => 'time_in',
                'scanned_at' => now()->subMinute(),
                'server_received_at' => now(),
                'processed_at' => $resolved ? now() : null,
                'device_id' => 'eventia-demo-help-desk',
                'dedup_key' => hash('sha256', "{$day->id}:{$qr}"),
            ]);
            PendingStudentLink::create([
                'event_id' => $day->event_id,
                'event_participation_scope_id' => $session->event_participation_scope_id,
                'organization_id' => $day->event->organization_id,
                'raw_scan_id' => $scan->id,
                'qr_code_value' => $qr,
                'status' => $status,
                'resolved_student_id' => $resolved ? $resolvedUser->id : null,
                'resolved_by' => $resolved ? $president->id : null,
                'resolved_at' => $resolved ? now() : null,
                'flagged_by' => $status === 'flagged' ? $president->id : null,
                'flagged_at' => $status === 'flagged' ? now() : null,
                'notes' => match ($status) {
                    'flagged' => 'Verify the printed student ID before linking.',
                    'resolved' => 'Matched the participant against the registration list.',
                    default => null,
                },
            ]);
        }
    }

    private function participantScenarios(User $officeAdmin, User $osa, Department $department, Venue $venue): void
    {
        $event = $this->proposal($officeAdmin, $venue, 'Kabacan Community Extension Fair (participant PPAs)', now()->addDays(18));
        $this->advance($event);
        $event->refresh();
        $scopes = app(ParticipationScopeService::class);
        $packets = app(ParticipantPpaPacketService::class);
        $evidence = 'demo/scenarios/delegation-checklist.pdf';
        $storage = Storage::disk('local');
        $storage->put($evidence, Pdf::loadHTML('<h1>Delegation checklist</h1><p>Transportation, first aid, and emergency contacts confirmed for the Kabacan Extension Fair.</p>')->output());
        $checklist = new UploadedFile($storage->path($evidence), 'delegation-checklist.pdf', 'application/pdf', null, true);

        foreach ([
            'draft' => 'Public Service Volunteers',
            'submitted' => 'Youth Media Collective',
            'under_review' => 'Campus Research Network',
            'revision_requested' => 'Kabacan Student Outreach Corps',
            'approved' => 'Community GIS Guild',
            'rejected' => 'Student Enterprise Network',
            'withdrawn' => 'Campus Literacy Circle',
            'not_required' => 'Student First Aid Volunteers',
        ] as $status => $name) {
            $organization = $this->organization($name.' (Demo)', 'PPA-'.strtoupper($status), 'administrative_office', $department);
            $proponent = $this->account('scenario.ppa.'.$status.'@usm.edu.ph', $name.' Coordinator');
            $this->assignment($proponent, 'Office Event Admin', $event->schoolYear, $osa, $organization);
            $scopes->createParticipantScopes($event, $officeAdmin, 'organization', [$organization->id], [], 'self_scanning', $status !== 'not_required', true);
            $scope = $event->participationScopes()->where('organization_id', $organization->id)->sole();
            if ($status === 'not_required') {
                continue;
            }
            if ($status === 'withdrawn') {
                $scope->update(['ppa_status' => EventParticipationScope::PPA_WITHDRAWN, 'review_remarks' => 'The delegation withdrew due to a conflicting community visit.']);

                continue;
            }

            $data = [
                'proponent_name' => $proponent->name,
                'proponent_position' => 'Delegation Coordinator',
                'proponent_organization' => $organization->name,
                'proponent_email' => $proponent->email,
                'delegate_count' => 12,
                'beneficiaries' => 'Student volunteers from the Kabacan campus.',
                'source_of_fund' => 'Unit operating funds',
                'budget_cost' => 0,
            ];
            if ($status === 'draft') {
                $packets->saveDraft($scope, $proponent, $data);

                continue;
            }
            $packets->submitPacket($scope, $proponent, $data, $checklist);
            $this->routeDemoTasks($scope->workflowRun()->sole());
            if ($status === 'submitted') {
                continue;
            }

            $run = $scope->workflowRun()->sole();
            $this->decide($run->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->sole(), 'approved');
            if ($status === 'under_review') {
                $scope->update(['ppa_status' => EventParticipationScope::PPA_UNDER_REVIEW]);

                continue;
            }
            $task = $run->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->sole();
            match ($status) {
                'revision_requested' => $this->decide($task, $status, 'Confirm the number of available volunteers.', 'beneficiaries'),
                'rejected' => $this->decide($task, $status, 'The delegation cannot meet the activity safety requirements.'),
                'approved' => $this->decide($task, $status),
            };
        }
    }

    private function hrEvent(Organization $hr, User $hrAdmin, User $employee, SchoolYear $year, Venue $venue): void
    {
        $event = Event::create([
            'organization_id' => $hr->id,
            'school_year_id' => $year->id,
            'event_domain' => 'hr',
            'title' => self::EVENT_PREFIX.'Faculty and Staff Service Orientation',
            'proposal_category' => 'activity',
            'status' => Event::STATUS_APPROVED,
            'lifecycle_phase' => 'scheduled',
            'start_date' => today()->addDays(9),
            'end_date' => today()->addDays(9),
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'location_details' => $venue->displayName(),
            'proponent_user_id' => $hrAdmin->id,
        ]);
        $event->eventDays()->create([
            'day_number' => 1,
            'date' => $event->start_date,
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);
        app(ParticipationScopeService::class)->ensureOrganizerScope($event);
        EmployeeRosterEntry::create([
            'user_id' => $employee->id,
            'employee_id' => 'DEMO-CT-F001',
            'qr_code_value' => 'DEMO-CT-F001',
            'email' => $employee->email,
            'name' => $employee->name,
            'user_type' => 'faculty',
            'office_department' => 'Department of Civic Technology',
            'college_id' => $employee->college_id,
            'position_title' => 'Assistant Professor',
            'status' => EmployeeRosterEntry::STATUS_ACTIVE,
            'verified_by' => $hrAdmin->id,
            'verified_at' => now(),
        ]);
    }
}
