<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProgramRequest;
use App\Models\Department;
use App\Models\Program;
use App\Services\ProgramManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProgramController extends Controller
{
    public function workspace(Request $request): View
    {
        abort_unless($request->user()?->hasRole('Super Admin (OSA)'), 403);

        return view('dashboard.master-data.index', [
            'resource' => 'programs',
            'label' => 'Program',
            'parentLabel' => 'Department',
            'parentKey' => 'department_id',
            'parents' => Department::with('college')->orderBy('name')->get(),
            'records' => Program::with('department.college')->orderBy('name')->get(),
            'parentRelation' => 'department',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasRole('Super Admin (OSA)'), 403);

        return response()->json(['programs' => Program::with('department')->orderBy('name')->get()]);
    }

    public function store(SaveProgramRequest $request, ProgramManagementService $service): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $service->save($request->validated(), $request->user()), 'Program created.', 201);
    }

    public function update(SaveProgramRequest $request, Program $program, ProgramManagementService $service): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $service->save($request->validated(), $request->user(), $program), 'Program updated.');
    }

    private function respond(Request $request, Program $program, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->routeIs('dashboard.programs.workspace.*')) {
            return redirect()->route('dashboard.programs.workspace.index')->with('success', $message);
        }

        return response()->json(['program' => $program->load('department')], $status);
    }
}
