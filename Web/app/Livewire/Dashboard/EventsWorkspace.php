<?php

namespace App\Livewire\Dashboard;

use App\Models\Event;
use App\Models\User;
use App\Services\DashboardEventWorkspaceService;
use App\Services\EventAccessGuard;
use App\Services\EventProposalSubmissionGuard;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class EventsWorkspace extends Component
{
    use WithPagination;

    #[Url(except: 'organized')]
    public string $workspace = 'organized';

    #[Url(except: '')]
    public string $status = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

    #[Url(as: 'school_year', except: '')]
    public string $schoolYear = '';

    #[Locked]
    public ?string $activeEventId = null;

    public function mount(
        ?string $workspace = null,
        ?string $status = null,
        ?string $search = null,
        int $perPage = 15,
        ?string $modal = null,
        ?string $eventId = null,
        ?string $schoolYear = null,
    ): void {
        $this->workspace = $workspace === 'participating' ? 'participating' : 'organized';
        $this->status = (string) $status;
        $this->search = trim((string) $search);
        $this->perPage = $this->normalizePerPage($perPage);
        $this->schoolYear = $this->workspace === 'organized' ? (string) $schoolYear : '';

        if ($user = auth()->user()) {
            if ($this->schoolYear === '') {
                app(DashboardEventWorkspaceService::class)->refreshLifecycleForDashboard($user);
            }

            if (filled($modal) && filled($eventId)) {
                $this->openModal((string) $modal, (string) $eventId);
            }
        }
    }

    public function setWorkspace(string $workspace): void
    {
        $this->workspace = $workspace === 'participating' ? 'participating' : 'organized';
        $this->schoolYear = '';
        $this->resetPage();
    }

    public function setStatus(?string $status = null): void
    {
        $this->status = (string) $status;
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if ($property === 'schoolYear') {
            $this->resetPage();
        }

        if ($property === 'search') {
            $this->search = trim($this->search);
            $this->resetPage();
        }

        if ($property === 'perPage') {
            $this->perPage = $this->normalizePerPage($this->perPage);
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->status = '';
        $this->search = '';
        $this->perPage = 15;
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function applyFilters(): void
    {
        $this->search = trim($this->search);
        $this->perPage = $this->normalizePerPage($this->perPage);
        $this->resetPage();
    }

    public function openModal(string $modal, string $eventId): void
    {
        abort_unless(in_array($modal, [
            'workflow',
            'proposal-edit',
        ], true), 404);

        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $event = app(DashboardEventWorkspaceService::class)->eventForWorkspace($user, $this->workspace, $eventId);
        abort_if($event->isInternal(), 403);

        if ($modal === 'proposal-edit') {
            $this->redirectRoute('dashboard.proposal-drafts.edit', ['event' => $eventId]);

            return;
        }

        // Submitting and tracking a proposal has its own page; only invitations stay in a dialog.
        if ($modal === 'workflow' && $this->workspace === 'organized') {
            $this->redirectRoute('dashboard.events.checklist', ['event' => $eventId]);

            return;
        }

        $this->activeEventId = $eventId;
    }

    public function closeModal(): void
    {
        $this->activeEventId = null;
    }

    #[On('event-proposal-workflow-updated')]
    #[On('participant-scopes-updated')]
    public function refreshWorkspace(): void {}

    public function render(DashboardEventWorkspaceService $workspaceService, EventProposalSubmissionGuard $submissionGuard)
    {
        $user = auth()->user();
        $historicalSchoolYears = $workspaceService->historicalSchoolYearsFor($user);
        $schoolYearId = $this->workspace === 'organized' && $historicalSchoolYears->contains('id', $this->schoolYear)
            ? $this->schoolYear : null;
        $counts = $workspaceService->countsFor($user, $schoolYearId);
        $events = $workspaceService->eventsFor(
            user: $user,
            workspace: $this->workspace,
            status: $this->status !== '' ? $this->status : null,
            search: $this->search,
            perPage: $this->perPage,
            schoolYearId: $schoolYearId,
        );
        $events->getCollection()->loadMissing(['canonicalPpaPacket.attachments', 'workflowRun.tasks']);
        $venueStatuses = $events->getCollection()
            ->mapWithKeys(fn (Event $event): array => [$event->id => $submissionGuard->venueStatus($event)]);

        $activeEvent = $this->activeEventId
            ? $workspaceService->eventForWorkspace($user, $this->workspace, $this->activeEventId)
            : null;

        return view('livewire.dashboard.events-workspace', [
            'events' => $events,
            'venueStatuses' => $venueStatuses,
            'user' => $user,
            'workspaceService' => $workspaceService,
            'eventAccess' => app(EventAccessGuard::class),
            'canCreateInternal' => app(\App\Services\OrganizerProposalDraftService::class)->canCreateInternal($user),
            'canCreateProposals' => $user->can('create-proposals'),
            'workspace' => $this->workspace,
            'schoolYearId' => $schoolYearId,
            'historicalSchoolYears' => $historicalSchoolYears,
            'organizedEventsCount' => $counts['organized'],
            'participatingEventsCount' => $counts['participating'],
            'statusFilters' => $workspaceService->statusFiltersFor($user),
            'activeFilterCount' => collect([$this->status, $this->search])->filter(fn ($value) => filled($value))->count(),
            'activeEvent' => $activeEvent,
        ]);
    }

    private function normalizePerPage(int $perPage): int
    {
        return in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;
    }
}
