<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOsaAuthorityOverrideRequest;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OsaAuthorityOverride;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\OrganizationManagementService;
use App\Services\OsaAuthorityOverrideService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminAccessController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeOsa($request);

        $tab = $request->query('tab');
        $organizationFilters = $request->only(['org_search', 'org_type', 'org_status', 'orgsPage', 'orgs_page']);
        if ($tab === 'organizations' || ($tab === null && $organizationFilters !== [])) {
            $request->session()->reflash();

            return redirect()->route('dashboard.organizations.index', $organizationFilters);
        }

        $legacyTab = match ($tab) {
            'assignments' => 'organization-admins',
            'audit' => 'audit-history',
            default => null,
        };

        if ($legacyTab !== null) {
            $request->session()->reflash();

            return redirect()->route('dashboard.admin-users', ['tab' => $legacyTab] + $request->except('tab'));
        }

        $activeTab = $tab ?? match (true) {
            $request->hasAny(['appointments_page', 'appointmentsPage']) => 'approvers',
            $request->hasAny(['audit_page', 'auditPage', 'audit_search', 'audit_action', 'audit_from', 'audit_to']) => 'audit-history',
            $request->hasAny(['overrides_page', 'overridesPage', 'override_search', 'override_action', 'override_status']) => 'overrides',
            default => 'organization-admins',
        };

        $errors = $request->session()->get('errors');
        if ($errors?->getBag('appointment')->any() || $request->old('role') === 'Venue Custodian') {
            $activeTab = 'approvers';
        } elseif ($errors?->getBag('osa')->any()) {
            $activeTab = 'osa-staff';
        } elseif ($request->old('override_form')) {
            $activeTab = 'overrides';
        }

        $currentAy = $this->defaultAcademicYear();

        $activeOrganizations = Organization::with(['college', 'department'])
            ->whereIn('type', OrganizationManagementService::ORGANIZATION_TYPES)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $colleges = College::with('departments.college')->orderBy('name')->get();
        $schoolYears = SchoolYear::query()->orderByDesc('starts_on')->get();
        $assignableRoles = AdminAssignmentService::OSA_ASSIGNABLE_ROLES;
        $stats = [
            'active_assignments' => AdminAssignment::where('status', AdminAssignment::STATUS_ACTIVE)->count(),
            'active_overrides' => OsaAuthorityOverride::where('status', OsaAuthorityOverride::STATUS_ACTIVE)->count(),
        ];
        $overrideAssignments = AdminAssignment::with(['user', 'organization'])
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->where('role_name', '!=', AdminAssignmentService::OSA_ROLE)
            ->whereNotIn('role_name', array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))
            ->get()
            ->sortBy(fn (AdminAssignment $assignment) => $assignment->user?->name)
            ->values();
        $overridePerson = Str::isUuid($request->old('target_user_id'))
            ? User::find($request->old('target_user_id'), ['id', 'name', 'email'])
            : null;

        $oldOsaPerson = $this->oldAppointmentPerson($request, 'osa_user_id');
        $oldAppointmentPerson = $this->oldAppointmentPerson($request, 'appointment_user_id');

        return view('dashboard.admin-users.index', compact(
            'oldOsaPerson',
            'oldAppointmentPerson',
            'currentAy',
            'overrideAssignments',
            'overridePerson',
            'activeOrganizations',
            'colleges',
            'schoolYears',
            'assignableRoles',
            'stats',
            'activeTab'
        ));
    }

    private function oldAppointmentPerson(Request $request, string $field): ?array
    {
        $id = $request->old($field);
        $user = Str::isUuid($id) ? User::find($id) : null;

        return $user ? $user->only(['id', 'name', 'email']) + ['detail' => null] : null;
    }

    public function organizations(Request $request)
    {
        $this->authorizeOsa($request);

        if ($request->has('orgs_page') && ! $request->has('orgsPage')) {
            $request->session()->reflash();

            return redirect()->route('dashboard.organizations.index', ['orgsPage' => $request->query('orgs_page')] + $request->except('orgs_page'));
        }

        return view('dashboard.organizations.index', [
            'colleges' => College::with(['departments', 'programs'])->orderBy('name')->get(),
        ]);
    }

    public function searchUsers(Request $request)
    {
        $this->authorizeOsa($request);

        $query = trim((string) $request->input('q', ''));
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $like = '%'.$query.'%';

        $users = User::query()
            ->where(function ($builder) use ($like) {
                $builder->whereLike('email', $like)
                    ->orWhereLike('student_id_number', $like)
                    ->orWhereLike('name', $like);
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email', 'student_id_number', 'program_code', 'year_level']);

        return response()->json($users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'student_id_number' => $user->student_id_number,
            'detail' => self::personDetail($user),
        ])->values());
    }

    public function searchStudents(Request $request): JsonResponse
    {
        $this->authorizeOsa($request);

        return $this->searchAppointmentPeople($request, User::query()->where('user_type', 'student'));
    }

    public function searchOsaCandidates(Request $request, AdminAssignmentService $service): JsonResponse
    {
        $this->authorizeOsa($request);

        return $this->searchAppointmentPeople($request, User::query()
            ->whereNotIn('id', $service->activeOsaAssignments()->select('user_id')));
    }

    public function searchInstitutionalCandidates(Request $request): JsonResponse
    {
        $this->authorizeOsa($request);

        $role = $request->query('role');
        if (! is_string($role) || ! array_key_exists($role, AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS)) {
            return response()->json([]);
        }

        $users = $role === 'Chief Security'
            ? User::role(['Faculty', 'Chief Security'])->withoutRole(AdminAssignmentService::OSA_ROLE)
            : User::role('Faculty');

        return $this->searchAppointmentPeople($request, $users);
    }

    private function searchAppointmentPeople(Request $request, Builder $users): JsonResponse
    {
        $query = $request->query('q', '');
        $query = is_string($query) ? trim($query) : '';
        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $like = '%'.$query.'%';
        $people = $users->where(function (Builder $builder) use ($like) {
            $builder->whereLike('email', $like)
                ->orWhereLike('student_id_number', $like)
                ->orWhereLike('name', $like);
        })
            ->with(['department:id,name', 'college:id,name'])
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email', 'user_type', 'student_id_number', 'program_code', 'year_level', 'department_id', 'college_id']);

        return response()->json($people->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'detail' => ($user->user_type === 'student' ? self::personDetail($user) : null)
                ?? $user->department?->name
                ?? $user->college?->name,
        ])->values());
    }

    /**
     * One distinguishing line for the person picker: student ID, program, and year when known.
     */
    private static function personDetail(User $user): ?string
    {
        $program = trim(implode(' ', array_filter([
            $user->program_code,
            $user->year_level ? str_replace('_', ' ', $user->year_level) : null,
        ])));

        $parts = array_filter([$user->student_id_number, $program]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    public function store(Request $request, AdminAssignmentService $service)
    {
        $this->authorizeOsa($request);
        $this->normalizeAssignmentPerson($request);

        $defaultYear = $this->defaultAcademicYear();
        if ($request->boolean('coverage_present') && ! $request->has('program_ids')) {
            $request->merge(['program_ids' => []]);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['nullable', 'string', 'max:255'],
            'person_query' => ['nullable', 'string', 'max:255'],
            'email' => ['required_without:student_id_number', 'nullable', 'email', 'max:255'],
            'student_id_number' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', Rule::in(AdminAssignmentService::OSA_DIRECT_ASSIGNABLE_ROLES)],
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'college_id' => ['nullable', 'uuid', 'exists:colleges,id'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'term_start' => ['nullable', 'date'],
            'term_end' => ['nullable', 'date', ...($request->input('role') === 'Venue Custodian' ? [] : ['after_or_equal:term_start'])],
            'position_title' => ['nullable', 'string', 'max:120'],
            'is_primary_admin' => ['nullable', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($request, $defaultYear) {
            if ($request->filled('email') && ! User::isInstitutionalEmail($request->input('email'))) {
                $validator->errors()->add($request->filled('person_query') ? 'person_query' : 'email', AdminAssignmentService::nonInstitutionalEmailMessage());
            }
            $this->validateAssignmentScope($validator, $request, $defaultYear);
        });

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        DB::transaction(function () use ($defaultYear, $request, $service, $validator): void {
            $targetUser = $this->resolveOrCreateUser($request);
            [$organization, $college] = $this->resolveAssignmentScope($request);

            $service->createAssignment(
                user: $targetUser,
                roleName: $request->input('role'),
                organization: $organization,
                college: $college,
                academicYear: $validator->validated()['academic_year'] ?? $defaultYear ?? AdminAssignment::YEAR_UNASSIGNED,
                termStart: $request->input('term_start'),
                termEnd: $request->input('term_end'),
                positionTitle: $request->input('position_title'),
                approvedBy: $request->user(),
                isPrimaryAdmin: $request->input('role') === 'Venue Custodian' ? false : $request->boolean('is_primary_admin', true)
            );
        });

        return redirect()->route('dashboard.admin-users', ['tab' => $request->input('role') === 'Venue Custodian' ? 'approvers' : 'organization-admins'])
            ->with('success', 'Admin assignment activated.');
    }

    public function appointOsa(Request $request, AdminAssignmentService $service): RedirectResponse
    {
        $this->authorizeOsa($request);
        $data = $request->validateWithBag('osa', [
            'osa_user_id' => ['required_without:osa_email', 'nullable', 'uuid', 'exists:users,id'],
            'osa_email' => ['required_without:osa_user_id', 'nullable', 'email', 'max:255'],
        ]);
        $userId = $data['osa_user_id'] ?? null;
        $person = $userId !== null
            ? User::find($userId)
            : User::whereRaw('LOWER(email) = ?', [mb_strtolower($data['osa_email'])])->first();

        if (! $person) {
            return back()->withErrors($userId !== null
                ? ['osa_user_id' => 'No Eventia account was found for this selection.']
                : ['osa_email' => 'No Eventia account was found for this email.'], 'osa')->withInput();
        }

        try {
            $service->appointOsa($person, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors(), 'osa')->withInput();
        }

        return redirect()->route('dashboard.admin-users', ['tab' => 'osa-staff'])->with('success', 'OSA access activated.');
    }

    public function revokeOsa(Request $request, AdminAssignment $assignment, AdminAssignmentService $service): RedirectResponse
    {
        $this->authorizeOsa($request);
        abort_unless($assignment->role_name === AdminAssignmentService::OSA_ROLE, 404);
        $data = $request->validateWithBag('osa', ['reason' => ['nullable', 'string', 'max:1000']]);

        try {
            $service->revokeAssignment($assignment, $request->user(), $data['reason'] ?? null);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors(), 'osa');
        }

        if ($assignment->user_id === $request->user()->id && ! $request->user()->fresh()->hasEffectiveOsaAuthority()) {
            return app(AuthController::class)->logout($request);
        }

        return redirect()->route('dashboard.admin-users', ['tab' => 'osa-staff'])->with('success', 'OSA access revoked.');
    }

    public function appointInstitutional(Request $request, AdminAssignmentService $service): RedirectResponse
    {
        $this->authorizeOsa($request);
        $data = $request->validateWithBag('appointment', [
            'appointment_user_id' => ['required_without:appointment_email', 'nullable', 'uuid', 'exists:users,id'],
            'appointment_email' => ['required_without:appointment_user_id', 'nullable', 'email', 'max:255'],
            'appointment_role' => ['required', Rule::in(array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))],
            'appointment_year' => ['required', 'uuid', 'exists:school_years,id'],
            'appointment_scope' => ['nullable', 'uuid'],
        ]);

        $userId = $data['appointment_user_id'] ?? null;
        $person = $userId !== null
            ? User::find($userId)
            : User::whereRaw('LOWER(email) = ?', [mb_strtolower($data['appointment_email'])])->first();
        $scopeId = $data['appointment_scope'] ?? null;
        $scopeColumn = AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS[$data['appointment_role']];
        $scope = match ($scopeColumn) {
            'organization_id' => Organization::find($scopeId),
            'department_id' => Department::find($scopeId),
            'college_id' => College::find($scopeId),
            default => null,
        };

        if (! $person) {
            return back()->withErrors($userId !== null
                ? ['appointment_user_id' => 'No Eventia account was found for this selection.']
                : ['appointment_email' => 'No Eventia account was found for this email.'], 'appointment')->withInput();
        }

        if (($scopeColumn === null && $scopeId) || ($scopeColumn !== null && ! $scope)) {
            return back()->withErrors(['appointment_scope' => 'Select the scope for this institutional role.'], 'appointment')->withInput();
        }

        try {
            $service->appointInstitutional($person, $data['appointment_role'], SchoolYear::findOrFail($data['appointment_year']), $scope, $request->user());
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            if ($userId !== null && isset($errors['appointment_email'])) {
                $errors['appointment_user_id'] = $errors['appointment_email'];
                unset($errors['appointment_email']);
            }

            return back()->withErrors($errors, 'appointment')->withInput();
        }

        return $this->redirectToAppointments('Institutional appointment saved.');
    }

    public function revokeInstitutional(Request $request, AdminAssignment $assignment, AdminAssignmentService $service): RedirectResponse
    {
        $this->authorizeOsa($request);
        $data = $request->validateWithBag('appointment', ['reason' => ['nullable', 'string', 'max:1000']]);
        $service->revokeInstitutional($assignment, $request->user(), $data['reason'] ?? 'Revoked by OSA.');

        return $this->redirectToAppointments('Institutional appointment revoked.');
    }

    private function redirectToAppointments(string $message): RedirectResponse
    {
        return redirect()->route('dashboard.admin-users', ['tab' => 'approvers'])->with('success', $message);
    }

    public function storeOrganization(Request $request, OrganizationManagementService $service)
    {
        $this->authorizeOsa($request);

        if ($request->boolean('coverage_present') && ! $request->has('program_ids')) {
            $request->merge(['program_ids' => []]);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'acronym' => ['required', 'string', 'max:20'],
            'type' => ['required', Rule::in(OrganizationManagementService::ORGANIZATION_TYPES)],
            'college_id' => ['nullable', 'uuid', 'exists:colleges,id'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['uuid', 'exists:programs,id'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator, 'organization')->withInput();
        }

        try {
            $service->create($validator->validated(), $request->user());
        } catch (ValidationException $exception) {
            return redirect()->back()
                ->withErrors($exception->errors(), 'organization')
                ->withInput();
        }

        return redirect()->route('dashboard.organizations.index')
            ->with('success', 'Organization created.');
    }

    public function updateOrganization(Organization $organization, Request $request, OrganizationManagementService $service)
    {
        $this->authorizeOsa($request);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'acronym' => ['required', 'string', 'max:20'],
            'college_id' => ['nullable', 'uuid', 'exists:colleges,id'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['uuid', 'exists:programs,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator, 'organization')
                ->withInput()
                ->with('org_edit_error_id', $organization->id);
        }

        try {
            $service->update($organization, $validator->validated(), $request->user());
        } catch (ValidationException $exception) {
            return redirect()->back()
                ->withErrors($exception->errors(), 'organization')
                ->withInput()
                ->with('org_edit_error_id', $organization->id);
        }

        return redirect()->route('dashboard.organizations.index')
            ->with('success', 'Organization updated.');
    }

    public function revoke(AdminAssignment $assignment, Request $request, AdminAssignmentService $service)
    {
        $this->authorizeOsa($request);

        abort_if($assignment->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION, 404);

        $request->validate(['reason' => 'nullable|string|max:1000']);

        $service->revokeAssignment($assignment, $request->user(), $request->input('reason'));

        return redirect()->route('dashboard.admin-users', ['tab' => $assignment->role_name === 'Venue Custodian' ? 'approvers' : 'organization-admins'])
            ->with('success', 'Admin assignment revoked.');
    }

    public function expire(AdminAssignment $assignment, Request $request, AdminAssignmentService $service)
    {
        $this->authorizeOsa($request);

        abort_if($assignment->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION, 404);

        $service->expireAssignment($assignment, $request->user());

        return redirect()->route('dashboard.admin-users', ['tab' => $assignment->role_name === 'Venue Custodian' ? 'approvers' : 'organization-admins'])
            ->with('success', 'Admin assignment expired.');
    }

    public function storeAuthorityOverride(StoreOsaAuthorityOverrideRequest $request, OsaAuthorityOverrideService $service): RedirectResponse
    {
        $override = $service->execute($request->validated(), $request->user());

        return redirect()->route('dashboard.admin-users', ['tab' => 'overrides'])
            ->with('success', str($override->action)->headline().' OSA override recorded.');
    }

    private function authorizeOsa(Request $request): void
    {
        if (! $request->user()?->hasEffectiveOsaAuthority()) {
            abort(403);
        }
    }

    private function validateAssignmentScope($validator, Request $request, ?string $defaultYear): void
    {
        $role = $request->input('role');
        $organization = $request->filled('organization_id')
            ? Organization::find($request->input('organization_id'))
            : null;

        if ($role === 'Venue Custodian' && ($organization || $request->filled('college_id'))) {
            $validator->errors()->add('organization_id', 'Venue Custodian accounts are linked to venues on the Venues page.');
        }

        if ($role === 'Venue Custodian') {
            $academicYear = $request->input('academic_year', $defaultYear);
            if (! is_string($academicYear) || ! SchoolYear::where('label', $academicYear)->exists()) {
                $validator->errors()->add('academic_year', 'Select an existing School Year for the Custodian assignment.');
            }
        }

        if ($organization && ! in_array($organization->type, OrganizationManagementService::ORGANIZATION_TYPES, true)) {
            $validator->errors()->add('organization_id', 'Select an active recognized organization.');
        }

        if ($role === 'Society Admin' && (! $organization || ! in_array($organization->type, ['society', 'non_academic_org'], true))) {
            $validator->errors()->add('organization_id', 'Select a society or recognized non-academic organization for Society Admin assignments.');
        }

        if ($role === 'LSG Admin') {
            if (! $request->filled('college_id')) {
                $validator->errors()->add('college_id', 'Select a College for LSG Admin assignments.');
            }

            if ($organization && $organization->type !== 'lsg') {
                $validator->errors()->add('organization_id', 'LSG Admin assignments must use an LSG organization.');
            }
        }

        if ($role === 'USG Admin') {
            if ($organization && $organization->type !== 'usg') {
                $validator->errors()->add('organization_id', 'USG Admin assignments must use the USG organization.');
            }

            if ($request->filled('college_id')) {
                $validator->errors()->add('college_id', 'USG Admin assignments are university-wide.');
            }
        }

        if ($role === 'Academic Unit Admin') {
            if (! $organization || $organization->type !== 'academic_unit') {
                $validator->errors()->add('organization_id', 'Select an academic unit organization for Academic Unit Admin assignments.');
            }
        }

        if ($role === 'Office Event Admin') {
            if (! $organization || $organization->type !== 'administrative_office') {
                $validator->errors()->add('organization_id', 'Select an administrative office for Office Event Admin assignments.');
            }

            if ($request->filled('college_id')) {
                $validator->errors()->add('college_id', 'Office Event Admin assignments are office-scoped, not college-scoped.');
            }
        }

        if ($request->filled('college_id') && $organization?->college_id && $organization->college_id !== $request->input('college_id')) {
            $validator->errors()->add('organization_id', 'Select an organization inside the selected College.');
        }
    }

    private function resolveOrCreateUser(Request $request): User
    {
        $user = null;

        if ($request->filled('student_id_number')) {
            $user = User::where('student_id_number', $request->input('student_id_number'))->first();
        }

        if (! $user && $request->filled('email')) {
            $user = User::where('email', $request->input('email'))->first();
        }

        if ($user) {
            return $user;
        }

        $email = $request->input('email');
        if (! $email) {
            throw ValidationException::withMessages([
                'person_query' => 'Select an existing account result, or create a new staff account with a USM email address.',
            ]);
        }

        $user = User::create([
            'name' => $request->input('name') ?: str($email)->before('@')->replace('.', ' ')->title(),
            'email' => $email,
            'password' => $request->filled('password') ? Hash::make($request->input('password')) : null,
            'user_type' => str_starts_with(strtolower($email), 's.') ? 'student' : 'faculty_or_staff_pending',
        ]);

        if ($user->user_type === 'student' && ! $user->hasRole('Student')) {
            $user->assignRole('Student');
        }

        return $user;
    }

    private function normalizeAssignmentPerson(Request $request): void
    {
        if ($request->filled('email') || $request->filled('student_id_number')) {
            return;
        }

        $query = trim((string) $request->input('person_query', ''));

        if ($query === '') {
            return;
        }

        if (str_contains($query, '@')) {
            $request->merge(['email' => $query]);

            return;
        }

        $request->merge(['student_id_number' => $query]);
    }

    private function resolveAssignmentScope(Request $request): array
    {
        $role = $request->input('role');
        $organization = $request->filled('organization_id') ? Organization::find($request->input('organization_id')) : null;
        $college = $request->filled('college_id') ? College::find($request->input('college_id')) : null;

        if (! $organization && $role === 'USG Admin') {
            $organization = Organization::where('type', 'usg')->where('status', 'active')->first();
        }

        if (! $organization && $role === 'LSG Admin' && $college) {
            $organization = Organization::where('type', 'lsg')->where('college_id', $college->id)->first();
        }

        if (! $college && $organization?->college_id) {
            $college = $organization->college;
        }

        return [$organization, $college];
    }

    private function defaultAcademicYear(): ?string
    {
        return SchoolYear::active()?->label;
    }
}
