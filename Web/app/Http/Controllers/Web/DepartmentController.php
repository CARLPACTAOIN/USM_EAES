<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Models\College;
use App\Models\Department;
use App\Services\DepartmentManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function workspace(Request $request): View
    {
        $this->authorizeOsa($request);

        return view('dashboard.master-data.index', [
            'resource' => 'departments',
            'label' => 'Department',
            'parentLabel' => 'College',
            'parentKey' => 'college_id',
            'parents' => College::orderBy('name')->get(),
            'records' => Department::with('college')->orderBy('name')->get(),
            'parentRelation' => 'college',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeOsa($request);

        $departments = Department::with('college')
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => $this->serializeDepartment($department));

        return response()->json([
            'departments' => $departments,
        ]);
    }

    public function store(StoreDepartmentRequest $request, DepartmentManagementService $service): JsonResponse|RedirectResponse
    {
        $department = $service->create($request->validated(), $request->user());

        return $this->respond($request, $department, 'Department created.', 201);
    }

    public function update(
        UpdateDepartmentRequest $request,
        Department $department,
        DepartmentManagementService $service
    ): JsonResponse|RedirectResponse {
        $department = $service->update($department, $request->validated(), $request->user());

        return $this->respond($request, $department, 'Department updated.');
    }

    private function respond(Request $request, Department $department, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->routeIs('dashboard.departments.workspace.*')) {
            return redirect()->route('dashboard.departments.workspace.index')->with('success', $message);
        }

        return response()->json(['department' => $this->serializeDepartment($department)], $status);
    }

    private function authorizeOsa(Request $request): void
    {
        abort_unless($request->user()?->hasRole('Super Admin (OSA)'), 403);
    }

    private function serializeDepartment(Department $department): array
    {
        $department->loadMissing('college');

        return [
            'id' => $department->id,
            'name' => $department->name,
            'code' => $department->code,
            'status' => $department->status,
            'college_id' => $department->college_id,
            'college' => [
                'id' => $department->college?->id,
                'name' => $department->college?->name,
                'code' => $department->college?->code,
            ],
        ];
    }
}
