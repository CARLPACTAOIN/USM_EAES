<?php

namespace App\Livewire\Dashboard;

use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\RawScan;
use App\Models\ScannerSession;
use App\Models\User;
use App\Services\AdminScopeService;
use App\Services\EventLifecycleService;
use App\Services\ParticipationScopeService;
use App\Services\ScannerAssignmentService;
use App\Services\ScannerSessionService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class EventScannerAccess extends Component
{
    use WithoutUrlPagination, WithPagination;

    public const RECENT_CONTACT_MINUTES = 15;

    #[Locked]
    public string $eventId;

    #[Locked]
    public bool $isParticipatingWorkspace = false;

    public ?string $scopeId = null;

    public string $scannerQuery = '';

    #[Locked]
    public array $selectedScannerIds = [];

    #[Locked]
    public ?string $receiptSessionId = null;

    public string $label = '';

    public string $reviewReason = '';

    public string $incidentOutcome = '';

    public ?string $notice = null;

    public ?string $errorNotice = null;

    public function mount(string $eventId, bool $isParticipatingWorkspace = false): void
    {
        $this->eventId = $eventId;
        $this->isParticipatingWorkspace = $isParticipatingWorkspace;
        $this->initializeDefaultScope();
    }

    public function setScope(?string $scopeId = null): void
    {
        $this->scopeId = filled($scopeId) ? $scopeId : null;
        $this->selectedScannerIds = [];
        $this->scannerQuery = '';
        $this->resetFeedback();
    }

    public function addScanner(string $scannerId): void
    {
        $this->resetFeedback();

        if (! $this->scopeId) {
            $this->addError('scopeId', 'Choose an attendance scope before adding scanners.');

            return;
        }

        $scope = EventParticipationScope::findOrFail($this->scopeId);
        $this->authorizeScannerScopeAccess($scope);

        $scanner = User::findOrFail($scannerId);
        $assignments = app(ScannerAssignmentService::class);

        if (! $assignments->canAssignScanner(auth()->user(), $scanner, $scope)) {
            $this->addError('scannerQuery', 'Select scanners from the selected attendance scope.');

            return;
        }

        if (! in_array($scannerId, $this->selectedScannerIds, true)) {
            $this->selectedScannerIds[] = $scannerId;
        }

        $this->scannerQuery = '';
    }

    public function removeScanner(string $scannerId): void
    {
        $this->selectedScannerIds = array_values(array_filter(
            $this->selectedScannerIds,
            fn (string $id) => $id !== $scannerId
        ));
    }

    public function clearSelected(): void
    {
        $this->selectedScannerIds = [];
        $this->scannerQuery = '';
        $this->resetFeedback();
    }

    public function assignScanners(): void
    {
        $this->resetFeedback();

        $event = $this->event();
        if ($event->status !== 'approved') {
            $this->errorNotice = 'Scanner assignments can only be created for approved events.';

            return;
        }

        abort_unless(auth()->user()?->can('assign-scanners-own'), 403);

        if (! $this->scopeId) {
            $this->addError('scopeId', 'Choose an attendance scope.');

            return;
        }

        $scannerIds = collect($this->selectedScannerIds)
            ->filter()
            ->unique()
            ->values();

        if ($scannerIds->isEmpty()) {
            $this->addError('selectedScannerIds', 'Choose at least one scanner from your authorized organization or college.');

            return;
        }

        $scope = EventParticipationScope::findOrFail($this->scopeId);
        abort_unless($scope->event_id === $event->id, 404);
        $this->authorizeScannerScopeAccess($scope);

        $assignments = app(ScannerAssignmentService::class);
        $scannerUsers = User::whereKey($scannerIds)->get()->keyBy('id');

        foreach ($scannerIds as $scannerId) {
            $scanner = $scannerUsers->get($scannerId);
            if (! $scanner || ! $assignments->canAssignScanner(auth()->user(), $scanner, $scope)) {
                $this->addError('selectedScannerIds', 'Select scanners from the selected attendance scope.');

                return;
            }
        }

        DB::transaction(function () use ($event, $scope, $scannerIds, $scannerUsers, $assignments): void {
            foreach ($scannerIds as $scannerId) {
                $assignments->assign(
                    event: $event,
                    scannerUser: $scannerUsers->get($scannerId),
                    assignedBy: auth()->user(),
                    label: $this->label !== '' ? $this->label : null,
                    maxDevices: 1,
                    participationScope: $scope
                );
            }
        });

        $count = $scannerIds->count();
        $this->notice = $count === 1
            ? 'Scanner assignment created.'
            : "{$count} scanner assignments created.";
        $this->selectedScannerIds = [];
        $this->scannerQuery = '';
        $this->label = '';
    }

    public function closeAssignment(string $assignmentId): void
    {
        $this->resetFeedback();
        $assignment = $this->managedAssignment($assignmentId);
        app(ScannerAssignmentService::class)->closeRoutine($assignment, auth()->user(), 'Routine closure from dashboard.');
        $this->notice = 'Scanner assignment closed for new captures.';
    }

    public function reviewLegacyAssignment(string $assignmentId, string $kind): void
    {
        $this->resetFeedback();
        $assignment = $this->managedAssignment($assignmentId);
        $this->validate(['reviewReason' => 'required|string|max:500']);
        app(ScannerAssignmentService::class)->reviewLegacy($assignment, auth()->user(), $kind, $this->reviewReason);
        $this->reviewReason = '';
        $this->notice = 'Scanner assignment review recorded.';
    }

    public function reviewLegacySession(string $sessionId, string $kind): void
    {
        $this->resetFeedback();
        $session = $this->managedSession($sessionId);
        $this->validate(['reviewReason' => 'required|string|max:500']);
        app(ScannerSessionService::class)->reviewLegacy($session, auth()->user(), $kind, $this->reviewReason);
        $this->reviewReason = '';
        $this->notice = 'Scanner session review recorded.';
    }

    public function revokeAssignment(string $assignmentId): void
    {
        $this->resetFeedback();

        $assignment = $this->managedAssignment($assignmentId);

        app(ScannerAssignmentService::class)->revoke(
            $assignment,
            auth()->user(),
            'Scanner assignment revoked from dashboard.'
        );

        $this->notice = 'Scanner assignment revoked.';
    }

    public function closeSession(string $sessionId): void
    {
        $this->resetFeedback();
        $session = $this->managedSession($sessionId);
        app(ScannerSessionService::class)->closeRoutine($session, auth()->user(), 'Routine closure from dashboard.');
        $this->notice = 'Scanner session closed for new captures.';
    }

    public function revokeSession(string $sessionId): void
    {
        $this->resetFeedback();

        $session = $this->managedSession($sessionId);

        app(ScannerSessionService::class)->revoke(
            $session,
            auth()->user(),
            'Revoked from dashboard.'
        );

        $this->notice = 'Scanner session revoked.';
    }

    public function showSessionReceipts(string $sessionId): void
    {
        $session = $this->managedSession($sessionId);
        abort_unless($session->activated_at, 404);
        $this->receiptSessionId = $this->receiptSessionId === $sessionId ? null : $sessionId;
        $this->incidentOutcome = '';
        $this->resetValidation('incidentOutcome');
        $this->resetPage(pageName: 'scanner-receipts');
    }

    public function reportLostDevice(string $sessionId): void
    {
        $this->resetFeedback();
        $session = $this->managedSession($sessionId);
        abort_unless($session->assignment && ($session->assignment->participationScope || $session->participationScope)
            && $session->activated_at, 404);

        app(ScannerSessionService::class)->reportDeviceLoss($session, auth()->user(), $this->incidentOutcome);
        $this->incidentOutcome = '';
        $this->notice = 'Lost-device incident recorded. Uploads are blocked for this device.';
    }

    private function managedAssignment(string $id): EventScannerAssignment
    {
        abort_unless(Str::isUuid($id), 404);
        $assignment = EventScannerAssignment::with('participationScope')->findOrFail($id);
        abort_unless($assignment->event_id === $this->eventId, 404);
        // Scoped sessions on legacy unscoped assignments must be managed one device at a time.
        abort_if($assignment->event_participation_scope_id === null
            && $assignment->scannerSessions()->whereNotNull('event_participation_scope_id')->exists(), 403);
        $this->authorizeScannerRecord($assignment->participationScope, $assignment->event_participation_scope_id !== null);

        return $assignment;
    }

    private function managedSession(string $id): ScannerSession
    {
        abort_unless(Str::isUuid($id), 404);
        $session = ScannerSession::with(['participationScope', 'assignment.participationScope'])->findOrFail($id);
        abort_unless($session->event_id === $this->eventId, 404);
        if ($session->assignment_id) {
            abort_unless($session->assignment?->event_id === $this->eventId, 404);
            abort_if(
                $session->assignment->event_participation_scope_id && $session->event_participation_scope_id
                    && $session->assignment->event_participation_scope_id !== $session->event_participation_scope_id,
                403
            );
        }
        $scope = $session->assignment?->participationScope ?? $session->participationScope;
        $this->authorizeScannerRecord($scope, $session->assignment_id !== null || $session->event_participation_scope_id !== null);

        return $session;
    }

    private function authorizeScannerRecord(?EventParticipationScope $scope, bool $requiresScope): void
    {
        if ($scope) {
            $this->authorizeScannerScopeAccess($scope);

            return;
        }
        abort_if($requiresScope, 403);
        abort_unless($this->canManageEvent($this->event()), 403);
    }

    public function render(): View
    {
        $event = $this->event();
        $managedScopes = $this->managedScopes($event);
        $this->loadScannerActivity($event, $managedScopes->modelKeys());
        $scannerScopes = $this->assignableScopes($managedScopes);
        $deadline = app(EventLifecycleService::class)->syncGraceEndsAt($event);
        $eventAllowsSync = in_array($event->status, [Event::STATUS_APPROVED, Event::STATUS_COMPLETED], true);
        $receiptSession = $event->scannerSessions->firstWhere('id', $this->receiptSessionId);
        $receipts = $receiptSession?->confirmedReceipts()
            ->with('student:id,name')
            ->latest('server_received_at')
            ->orderByDesc('id')
            ->simplePaginate(10, ['id', 'student_id', 'dedup_key', 'scan_type', 'scanned_at', 'server_received_at'], 'scanner-receipts');

        return view('livewire.dashboard.event-scanner-access', [
            'event' => $event,
            'scannerScopes' => $scannerScopes,
            'readiness' => $this->readiness($event, $scannerScopes),
            'live' => $this->liveStatus($event),
            'syncDeadline' => $deadline,
            'uploadStates' => $event->scannerSessions->mapWithKeys(
                fn (ScannerSession $session) => [$session->id => $this->uploadState($session, $deadline, $scannerScopes, $eventAllowsSync)]
            ),
            'receipts' => $receipts,
            'incidentOutcomes' => ScannerSessionService::DEVICE_LOSS_OUTCOMES,
            'eligibleScannerUsers' => $this->eligibleScannerUsers(),
            'selectedScanners' => $scannerScopes->contains('id', $this->scopeId)
                ? User::whereKey($this->selectedScannerIds)->orderBy('name')->get()
                : collect(),
            'canAssignScanners' => auth()->user()?->can('assign-scanners-own') ?? false,
        ]);
    }

    private function event(): Event
    {
        return Event::visibleTo(app(AdminScopeService::class)->forUser(auth()->user()))->findOrFail($this->eventId);
    }

    private function initializeDefaultScope(): void
    {
        $this->scopeId = $this->assignableScopes($this->managedScopes($this->event()))->first()?->id;
    }

    /** @param list<string> $scopeIds */
    private function loadScannerActivity(Event $event, array $scopeIds): void
    {
        $canAccessEvent = $this->canManageEvent($event);
        $assignments = $event->scannerAssignments()
            ->where(fn (Builder $query) => $query->whereIn('event_participation_scope_id', $scopeIds)
                ->when($canAccessEvent, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                    ->whereNull('event_participation_scope_id')
                    ->whereDoesntHave('scannerSessions', fn (Builder $query) => $query->whereNotNull('event_participation_scope_id')))))
            ->with(['participationScope.organization', 'participationScope.college', 'scannerUser', 'assignedBy'])
            ->withCount(['scannerSessions as active_sessions_count' => fn (Builder $query) => $query
                ->where('status', ScannerSession::STATUS_ACTIVE)
                ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))])
            ->latest()
            ->get();
        $scopedAssignmentIds = $assignments->whereNotNull('event_participation_scope_id')->modelKeys();

        $sessions = $event->scannerSessions()
            ->whereNotNull('activated_at')
            ->where(fn (Builder $query) => $query->whereIn('event_participation_scope_id', $scopeIds)
                ->orWhere(fn (Builder $query) => $query->whereNull('event_participation_scope_id')
                    ->where(fn (Builder $query) => $query->whereIn('assignment_id', $scopedAssignmentIds)
                        ->when($canAccessEvent, fn (Builder $query) => $query->orWhereNull('assignment_id')))))
            ->with([
                'scannerUser',
                'participationScope.organization',
                'participationScope.college',
                'assignment.participationScope.organization',
                'assignment.participationScope.college',
                'deviceLossIncident',
            ])
            ->withCount([
                'confirmedReceipts as received_scans_count',
                'confirmedReceipts as processing_scans_count' => fn (Builder $query) => $query->whereNotNull('student_id')->whereNull('processed_at'),
                'confirmedReceipts as unlinked_codes_count' => fn (Builder $query) => $query->whereNull('student_id')
                    ->select([])->selectRaw('count(distinct raw_scans.qr_code_value)'),
            ])
            ->latest('activated_at')
            ->get()
            ->filter(fn (ScannerSession $session): bool => $session->assignment_id === null
                || ($session->assignment?->event_id === $session->event_id && (
                    $session->event_participation_scope_id === null
                    || $session->assignment->event_participation_scope_id === null
                    || $session->assignment->event_participation_scope_id === $session->event_participation_scope_id
                )));

        $event->setRelation('scannerAssignments', $assignments)->setRelation('scannerSessions', $sessions);
    }

    /** @return array{string, ?string} */
    private function uploadState(ScannerSession $session, ?Carbon $deadline, Collection $scannerScopes, bool $eventAllowsSync): array
    {
        $closures = [$session->closure_kind, $session->assignment?->closure_kind];
        $routineUpload = $deadline !== null && $session->allowsRoutineUpload();
        $scopeId = $session->event_participation_scope_id ?? $session->assignment?->event_participation_scope_id;
        $hasRejections = $session->last_upload_rejected_count > 0;
        $rejectionGuidance = 'Ask the operator to check the rejection reasons in the scanner app.';

        return match (true) {
            $session->device_loss_audit_log_id !== null => [
                'Reported lost', 'Uploads are blocked. Review confirmed receipts and the incident outcome.',
            ],
            in_array(ScannerSession::CLOSURE_SECURITY, $closures, true) => [
                'Security revoked', 'Uploads are blocked. Review confirmed receipts.',
            ],
            ($deadline && now()->gt($deadline)) || $session->status === ScannerSession::STATUS_EXPIRED
                || ($session->expires_at && now()->gt($session->expires_at))
                || (! $routineUpload && $session->assignment?->expires_at?->isPast()) => [
                    'Overdue', 'Uploads are closed. Refer the operator to the administrator for this organization.',
                ],
            in_array(ScannerSession::CLOSURE_LEGACY_UNRESOLVED, $closures, true) => [
                'Review required', 'Review the historical closure before attempting an upload.',
            ],
            ! $eventAllowsSync => [
                'Event locked', 'Uploads require event approval.',
            ],
            ! $routineUpload && ($session->status === ScannerSession::STATUS_REVOKED || $session->assignment?->isActiveForSync() === false) => [
                'Upload unavailable', 'Ask the administrator for this organization to review scanner access.',
            ],
            $scopeId && ! $scannerScopes->contains('id', $scopeId) => [
                'Organization unavailable', 'Ask the administrator for this organization to review its approval and status.',
            ],
            $routineUpload => [
                $hasRejections ? 'Upload only · Last upload had rejections' : 'Upload only',
                'Only the original device can upload eligible scans captured before closure until the deadline.'
                    .($hasRejections ? ' '.$rejectionGuidance : ''),
            ],
            $hasRejections => ['Upload has rejections', $rejectionGuidance],
            $session->received_scans_count === 0 => [
                'No upload received', 'Contact the operator to check for scans waiting on the device.',
            ],
            default => ['Upload received', null],
        };
    }

    /**
     * What an organizer checks before the event (final audit E-02).
     *
     * @return array{scanners: int, phones: int, registered: ?int}|null
     */
    private function readiness(Event $event, Collection $scopes): ?array
    {
        if ($event->status !== Event::STATUS_APPROVED || $scopes->isEmpty() || $event->end_date?->lt(today())) {
            return null;
        }

        $participationScopes = app(ParticipationScopeService::class);
        $assignments = $event->scannerAssignments->filter(fn (EventScannerAssignment $assignment) => $assignment->isActive());
        // Employees are scanned by employee ID, so they have no QR to register.
        $usesStudentQr = $event->event_domain !== 'hr' && $scopes->every(fn (EventParticipationScope $scope) => $scope->participant_type !== 'hr_unit');

        return [
            'scanners' => $assignments->count(),
            'phones' => $this->activeSessions($event)->whereNotNull('roster_downloaded_at')
                ->whereIn('assignment_id', $assignments->modelKeys())->unique('assignment_id')->count(),
            'registered' => $usesStudentQr ? $scopes->sum(fn (EventParticipationScope $scope) => $participationScopes->audienceQuery($scope)->whereNotNull('users.qr_code_value')->count()) : null,
        ];
    }

    /**
     * What an organizer watches during the event (final audit E-01).
     *
     * @return array{phones: int, recent: int, last_contact: ?Carbon, processing: int, unlinked: int}|null
     */
    private function liveStatus(Event $event): ?array
    {
        if ($event->status !== Event::STATUS_APPROVED || ! today()->betweenIncluded($event->start_date, $event->end_date)) {
            return null;
        }

        $active = $this->activeSessions($event);
        $lastContact = $event->scannerSessions->max('last_seen_at');

        return [
            'phones' => $active->count(),
            'recent' => $active->filter(fn (ScannerSession $session) => $session->last_seen_at?->gte(now()->subMinutes(self::RECENT_CONTACT_MINUTES)))->count(),
            'last_contact' => $lastContact ? Carbon::parse($lastContact) : null,
            'processing' => (int) $event->scannerSessions->sum('processing_scans_count'),
            'unlinked' => RawScan::whereIn('scanner_session_id', $event->scannerSessions->modelKeys())
                ->whereNull('student_id')->distinct()->count('qr_code_value'),
        ];
    }

    private function activeSessions(Event $event): Collection
    {
        return $event->scannerSessions->filter(fn (ScannerSession $session) => $session->status === ScannerSession::STATUS_ACTIVE
            && ! $session->expires_at?->isPast());
    }

    private function assignableScopes(EloquentCollection $managedScopes): Collection
    {
        $participationScopes = app(ParticipationScopeService::class);

        return $managedScopes
            ->filter(fn (EventParticipationScope $scope) => $scope->status === EventParticipationScope::STATUS_ACTIVE
                && ! $participationScopes->runtimeGuard($scope))
            ->values();
    }

    private function managedScopes(Event $event): EloquentCollection
    {
        $user = auth()->user();
        if (! $user?->can('assign-scanners-own')) {
            return new EloquentCollection;
        }

        $participationScopes = app(ParticipationScopeService::class);
        $adminScope = app(AdminScopeService::class)->forUser($user);

        $event->loadMissing(['organization', 'participationScopes.organization', 'participationScopes.college', 'participationScopes.delegatedOrganization']);

        $scopes = $this->isParticipatingWorkspace
            ? $participationScopes->workspaceParticipantScopes($event, $user)
            : $event->participationScopes;

        return $scopes->filter(function (EventParticipationScope $scope) use ($event, $participationScopes, $adminScope): bool {
            $scope->setRelation('event', $event);

            return $participationScopes->authorityCanManageScope($adminScope, $scope);
        });
    }

    private function eligibleScannerUsers(): Collection
    {
        $search = trim($this->scannerQuery);

        if (! auth()->user()?->can('assign-scanners-own') || ! $this->scopeId || $search === '') {
            return collect();
        }

        $scope = EventParticipationScope::find($this->scopeId);
        if (! $scope || $scope->event_id !== $this->eventId) {
            return collect();
        }

        if (! $this->canManageScannerScope($scope)) {
            return collect();
        }

        return app(ScannerAssignmentService::class)->eligibleUsers(
            search: $search,
            limit: 8,
            admin: auth()->user(),
            participationScope: $scope
        )->reject(fn (User $user) => in_array($user->id, $this->selectedScannerIds, true));
    }

    private function canManageEvent(Event $event): bool
    {
        if ($this->isParticipatingWorkspace) {
            return false;
        }

        $user = auth()->user();
        if (! $user?->can('assign-scanners-own')) {
            return false;
        }

        $scope = app(AdminScopeService::class)->forUser($user);

        return $scope?->canAccessEvent($event) === true && (! $scope->isSuperAdmin() || $event->status !== Event::STATUS_DRAFT);
    }

    private function authorizeScannerScopeAccess(EventParticipationScope $scope): void
    {
        abort_unless(auth()->user()?->can('assign-scanners-own'), 403);
        abort_unless($scope->event_id === $this->eventId, 404);

        if ($this->canManageScannerScope($scope)) {
            return;
        }

        abort(403, 'Access denied. Restricted to scanner scopes you manage.');
    }

    private function canManageScannerScope(EventParticipationScope $scope): bool
    {
        $scopes = app(ParticipationScopeService::class);
        $user = auth()->user();

        return $scopes->canManageScope($user, $scope)
            && (! $this->isParticipatingWorkspace || $scopes->workspaceParticipantScopes($scope->event, $user)->contains($scope));
    }

    private function resetFeedback(): void
    {
        $this->notice = null;
        $this->errorNotice = null;
        $this->resetErrorBag();
    }
}
