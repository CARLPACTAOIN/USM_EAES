<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProposalProcessTemplateRequest;
use App\Http\Requests\UpdateProposalProcessTemplateVersionRequest;
use App\Models\College;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Services\OrganizationManagementService;
use App\Services\ProposalProcessTemplateManagementService;
use App\Services\ProposalWorkflowAssignmentResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProposalProcessTemplateController extends Controller
{
    public function index(
        Request $request,
        ProposalWorkflowAssignmentResolver $assignments,
        ProposalProcessTemplateManagementService $service
    ): View {
        $this->authorizeOsa($request);

        $templates = ProposalProcessTemplate::query()
            ->with([
                'creator',
                'versions' => fn ($query) => $query
                    ->withCount('workflowRuns')
                    ->withExists([
                        'applicabilityRules as has_active_default' => fn ($rules) => $rules->activeOrganizerDefaults(),
                    ])
                    ->with(['publisher', 'retirer', 'steps.prerequisiteSteps', 'applicabilityRules.college'])
                    ->orderByDesc('version_number'),
            ])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $versionStatuses = [];
        $defaultVersions = [];
        foreach ($templates as $template) {
            $latestPublished = $template->versions->firstWhere('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED);
            $activeVersion = null;
            $activeDefault = null;

            foreach ($template->versions as $version) {
                $status = $version->status;
                if ($status === ProposalProcessTemplateVersion::STATUS_PUBLISHED) {
                    $hasActiveRules = $version->applicabilityRules->contains('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE);
                    if ($template->status === ProposalProcessTemplate::STATUS_ACTIVE && $hasActiveRules) {
                        $activeVersion ??= $version->id;
                        if ($version->has_active_default) {
                            $status = 'active_default';
                            $activeDefault ??= $version->id;
                        }
                    } elseif (! $hasActiveRules && $latestPublished->version_number > $version->version_number) {
                        $status = 'superseded';
                    }
                }

                $versionStatuses[$version->id] = $status;
            }

            $defaultVersions[$template->id] = $activeDefault ?? $activeVersion ?? $latestPublished?->id ?? $template->versions->first()?->id;
        }

        $stats = [
            'total_templates' => ProposalProcessTemplate::query()->count(),
            'active_versions' => ProposalProcessTemplateVersion::query()->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED)->count(),
            'draft_versions' => ProposalProcessTemplateVersion::query()->where('status', ProposalProcessTemplateVersion::STATUS_DRAFT)->count(),
            'total_runs' => ProposalWorkflowRun::query()->count(),
        ];

        return view('dashboard.proposal-process-templates.index', [
            'templates' => $templates,
            'colleges' => College::query()->orderBy('name')->get(),
            'stepTypes' => $this->stepTypes(),
            'organizationTypes' => OrganizationManagementService::ORGANIZATION_TYPES,
            'stats' => $stats,
            'assignments' => $assignments,
            'templateManagement' => $service,
            'versionStatuses' => $versionStatuses,
            'defaultVersions' => $defaultVersions,
        ]);
    }

    public function store(
        StoreProposalProcessTemplateRequest $request,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        $version = $service->create($request->validated(), $request->user());

        return redirect()
            ->route('dashboard.proposal-process-templates.index', ['version' => $version->id])
            ->with('success', 'Approval route draft created successfully.');
    }

    public function update(
        UpdateProposalProcessTemplateVersionRequest $request,
        ProposalProcessTemplateVersion $version,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        try {
            $version = $service->updateDraft($version, $request->validated(), $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('dashboard.proposal-process-templates.index', [
                    'version' => $version->id,
                    'page' => $request->query('page'),
                ])
                ->withErrors($exception->errors())
                ->withInput();
        }

        return redirect()
            ->route('dashboard.proposal-process-templates.index', [
                'version' => $version->id,
                'page' => $request->query('page'),
            ])
            ->with('success', 'Approval route draft updated successfully.');
    }

    public function publish(
        Request $request,
        ProposalProcessTemplateVersion $version,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        $this->authorizeOsa($request);

        try {
            $version = $service->publish($version, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->to(route('dashboard.proposal-process-templates.index', [
                    'version' => $version->id,
                    'page' => $request->query('page'),
                ]).'#version-'.$version->id)
                ->withErrors($exception->errors())
                ->with('publish_error_version', $version->id);
        }

        return redirect()
            ->route('dashboard.proposal-process-templates.index', ['version' => $version->id])
            ->with('success', 'Approval route version published successfully and is now active.');
    }

    public function destroy(
        Request $request,
        ProposalProcessTemplateVersion $version,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        $this->authorizeOsa($request);
        $service->deleteDraft($version, $request->user());

        return redirect()->route('dashboard.proposal-process-templates.index')
            ->with('success', 'Approval route draft deleted.');
    }

    public function retire(
        Request $request,
        ProposalProcessTemplateVersion $version,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        $this->authorizeOsa($request);

        try {
            $version = $service->retire($version, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->back()
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('dashboard.proposal-process-templates.index', ['version' => $version->id])
            ->with('success', 'Approval route version retired successfully.');
    }

    public function createDraft(
        Request $request,
        ProposalProcessTemplateVersion $version,
        ProposalProcessTemplateManagementService $service
    ): RedirectResponse {
        $this->authorizeOsa($request);

        $draft = $service->createDraftFrom($version, $request->user());

        return redirect()
            ->route('dashboard.proposal-process-templates.index', ['version' => $draft->id])
            ->with('success', 'New draft version created successfully.');
    }

    private function authorizeOsa(Request $request): void
    {
        abort_unless($request->user()?->hasRole('Super Admin (OSA)'), 403);
    }

    /**
     * @return array<int, string>
     */
    private function stepTypes(): array
    {
        return [
            ProposalProcessStep::TYPE_INTAKE,
            ProposalProcessStep::TYPE_ENDORSEMENT,
            ProposalProcessStep::TYPE_REVIEW,
            ProposalProcessStep::TYPE_CLEARANCE,
            ProposalProcessStep::TYPE_APPROVAL,
        ];
    }
}
