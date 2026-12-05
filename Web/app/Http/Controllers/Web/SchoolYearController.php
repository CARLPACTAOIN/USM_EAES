<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseSchoolYearTransitionRequest;
use App\Http\Requests\OpenSchoolYearTransitionRequest;
use App\Http\Requests\StoreSchoolYearRequest;
use App\Http\Requests\UpdateSchoolYearRequest;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\SchoolYearLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolYearController extends Controller
{
    public function workspace(Request $request): View
    {
        $this->authorizeOsa($request);

        return view('dashboard.school-years.index', [
            'schoolYears' => SchoolYear::orderByDesc('starts_on')->get(),
            'activeYear' => SchoolYear::active(),
            'today' => today(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeOsa($request);

        $schoolYears = SchoolYear::with($this->relationships())
            ->orderByDesc('starts_on')
            ->get()
            ->map(fn (SchoolYear $schoolYear): array => $this->serializeSchoolYear($schoolYear));

        return response()->json([
            'school_years' => $schoolYears,
        ]);
    }

    public function store(StoreSchoolYearRequest $request, SchoolYearLifecycleService $service): JsonResponse|RedirectResponse
    {
        $schoolYear = $service->create($request->validated(), $request->user());

        return $this->respond($request, $schoolYear, 'School Year created.', 201);
    }

    public function update(UpdateSchoolYearRequest $request, SchoolYear $schoolYear, SchoolYearLifecycleService $service): RedirectResponse
    {
        $service->update($schoolYear, $request->validated(), $request->user());

        return $this->redirectToWorkspace('School Year updated.');
    }

    public function destroy(Request $request, SchoolYear $schoolYear, SchoolYearLifecycleService $service): RedirectResponse
    {
        $this->authorizeOsa($request);
        $service->delete($schoolYear, $request->user());

        return $this->redirectToWorkspace('Draft School Year deleted.');
    }

    public function activate(
        Request $request,
        SchoolYear $schoolYear,
        SchoolYearLifecycleService $service
    ): JsonResponse|RedirectResponse {
        $this->authorizeOsa($request);

        $confirmation = $request->routeIs('dashboard.school-years.workspace.*') ? $request->validate([
            'confirmation_label' => ['required', 'string'],
            'previous_active_id' => ['present', 'nullable', 'uuid'],
        ]) : [];

        $schoolYear = $service->activate($schoolYear, $request->user(), $confirmation['confirmation_label'] ?? null, $confirmation['previous_active_id'] ?? null);

        return $this->respond($request, $schoolYear, 'School Year activated.');
    }

    public function openTransition(
        OpenSchoolYearTransitionRequest $request,
        SchoolYear $schoolYear,
        SchoolYearLifecycleService $service
    ): JsonResponse|RedirectResponse {
        $schoolYear = $service->openTransition($schoolYear, $request->validated(), $request->user());

        return $this->respond($request, $schoolYear, 'School Year transition opened.');
    }

    public function closeTransition(
        CloseSchoolYearTransitionRequest $request,
        SchoolYear $schoolYear,
        SchoolYearLifecycleService $service
    ): JsonResponse|RedirectResponse {
        $schoolYear = $service->closeTransition($schoolYear, $request->user(), $request->closeReason());

        return $this->respond($request, $schoolYear, 'School Year transition closed.');
    }

    private function respond(Request $request, SchoolYear $schoolYear, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->routeIs('dashboard.school-years.workspace.*')) {
            return $this->redirectToWorkspace($message);
        }

        return response()->json(['school_year' => $this->serializeSchoolYear($schoolYear)], $status);
    }

    private function redirectToWorkspace(string $message): RedirectResponse
    {
        return redirect()->route('dashboard.school-years.workspace.index')->with('success', $message);
    }

    private function authorizeOsa(Request $request): void
    {
        abort_unless($request->user()?->hasRole('Super Admin (OSA)'), 403);
    }

    private function serializeSchoolYear(SchoolYear $schoolYear): array
    {
        $schoolYear->loadMissing($this->relationships());

        return [
            'id' => $schoolYear->id,
            'label' => $schoolYear->label,
            'starts_on' => $schoolYear->starts_on?->toDateString(),
            'ends_on' => $schoolYear->ends_on?->toDateString(),
            'status' => $schoolYear->status,
            'activated_at' => $schoolYear->activated_at?->toJSON(),
            'activated_by' => $this->serializeActor($schoolYear->activatedBy),
            'closed_at' => $schoolYear->closed_at?->toJSON(),
            'closed_by' => $this->serializeActor($schoolYear->closedBy),
            'transition_started_at' => $schoolYear->transition_started_at?->toJSON(),
            'transition_ends_at' => $schoolYear->transition_ends_at?->toDateString(),
            'transition_opened_by' => $this->serializeActor($schoolYear->transitionOpenedBy),
            'transition_closed_at' => $schoolYear->transition_closed_at?->toJSON(),
            'transition_closed_by' => $this->serializeActor($schoolYear->transitionClosedBy),
        ];
    }

    private function serializeActor(?User $actor): ?array
    {
        if (! $actor) {
            return null;
        }

        return [
            'id' => $actor->id,
            'name' => $actor->name,
            'email' => $actor->email,
        ];
    }

    private function relationships(): array
    {
        return [
            'activatedBy',
            'closedBy',
            'transitionOpenedBy',
            'transitionClosedBy',
        ];
    }
}
