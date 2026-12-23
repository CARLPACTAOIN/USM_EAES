<?php

namespace App\Livewire\Dashboard;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\User;
use App\Services\AdminScopeService;
use App\Services\ParticipationScopeService;
use App\Services\UnlinkedScanLinker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PendingQrLinks extends Component
{
    use WithPagination;

    private const STATUS_LABELS = [
        'pending' => 'Pending',
        'linked' => 'Linked',
        'flagged' => 'Flagged',
    ];

    #[Url(as: 'search', except: '')]
    public string $search = '';

    #[Url(as: 'source', except: '')]
    public string $source = '';

    #[Url(as: 'status', history: true, except: 'pending')]
    public string $status = 'pending';

    public array $resolveStudentIds = [];

    public array $resolveNotes = [];

    /** @var array<string, string> Student search text per unlinked scan (walkthrough F-072). */
    public array $studentSearch = [];

    public array $flagNotes = [];

    /** @var list<string> */
    public array $selectedLinks = [];

    public string $bulkFlagNotes = '';

    public ?string $notice = null;

    public ?string $errorNotice = null;

    public function mount(): void
    {
        $this->authorizeDashboardAccess();
        $this->search = trim((string) request('search', $this->search));
        $this->source = (string) request('source', $this->source);
    }

    public function updated(string $property): void
    {
        $this->notice = null;
        $this->errorNotice = null;

        if (in_array($property, ['search', 'source', 'status'], true)) {
            $this->selectedLinks = [];
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->source = '';
        $this->status = 'pending';
        $this->resetPage();
    }

    public function resolveLink(string $linkId): void
    {
        $this->resetFeedback();

        $pendingLink = PendingStudentLink::with(['participationScope', 'organization'])
            ->findOrFail($linkId);

        $this->authorizePendingLinkAccess($pendingLink, auth()->user());

        if ($pendingLink->status !== 'pending') {
            $this->errorNotice = 'Only unlinked scans can be resolved.';

            return;
        }

        $payload = [
            'student_id' => $this->resolveStudentIds[$linkId] ?? null,
            'notes' => $this->resolveNotes[$linkId] ?? null,
        ];

        $validator = Validator::make($payload, [
            'student_id' => ['required', 'uuid', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->get('student_id') as $message) {
                $this->addError("resolveStudentIds.{$linkId}", $message);
            }

            foreach ($validator->errors()->get('notes') as $message) {
                $this->addError("resolveNotes.{$linkId}", $message);
            }

            return;
        }

        $student = User::findOrFail($payload['student_id']);
        if (! $this->canResolveStudentForPendingLink($pendingLink, $student, auth()->user())) {
            // Show the refusal in the form instead of a silent 403 (walkthrough F-073).
            $this->addError("resolveStudentIds.{$linkId}", "{$student->name} is not in this event's audience for {$this->linkOrganizationName($pendingLink)}, so this scan cannot be linked to them.");

            return;
        }

        app(UnlinkedScanLinker::class)->link($pendingLink, $student, auth()->user(), $payload['notes']);

        unset($this->resolveStudentIds[$linkId], $this->resolveNotes[$linkId], $this->studentSearch[$linkId]);
        $this->notice = 'Unlinked scan resolved successfully.';
        $this->dispatch('pending-qr-link-resolved', id: $linkId);
    }

    /** Links every pending scan in the current filter that now belongs to a registered student. */
    public function matchRegistered(): void
    {
        $this->resetFeedback();
        $this->authorizeDashboardAccess();

        $matched = app(UnlinkedScanLinker::class)->match($this->filteredQuery('pending'), auth()->user());
        $this->notice = $matched === 0
            ? 'No new matches. The remaining scans do not belong to a registered student in the event audience.'
            : "Linked {$matched} ".Str::plural('QR code', $matched).' to registered students.';
        $this->selectedLinks = [];
    }

    public function flagSelected(): void
    {
        $this->resetFeedback();
        $this->validate([
            'selectedLinks' => ['required', 'array', 'max:50'],
            'selectedLinks.*' => ['uuid'],
            'bulkFlagNotes' => ['nullable', 'string', 'max:1000'],
        ], ['selectedLinks.required' => 'Select at least one scan to flag.']);

        $links = PendingStudentLink::with(['event', 'participationScope', 'organization'])
            ->whereKey($this->selectedLinks)->where('status', 'pending')->get();
        $links->each(fn (PendingStudentLink $link) => $this->authorizePendingLinkAccess($link, auth()->user()));
        DB::transaction(fn () => $links->each(fn (PendingStudentLink $link) => $this->flag($link, $this->bulkFlagNotes ?: null)));

        $this->notice = "Flagged {$links->count()} ".Str::plural('QR code', $links->count()).'.';
        $this->selectedLinks = [];
        $this->bulkFlagNotes = '';
    }

    public function flagLink(string $linkId): void
    {
        $this->resetFeedback();

        $pendingLink = PendingStudentLink::with(['participationScope', 'organization'])
            ->findOrFail($linkId);

        $this->authorizePendingLinkAccess($pendingLink, auth()->user());

        if ($pendingLink->status !== 'pending') {
            $this->errorNotice = 'Only unlinked scans can be flagged.';

            return;
        }

        $payload = [
            'notes' => $this->flagNotes[$linkId] ?? null,
        ];

        $validator = Validator::make($payload, [
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->get('notes') as $message) {
                $this->addError("flagNotes.{$linkId}", $message);
            }

            return;
        }

        $this->flag($pendingLink, $payload['notes']);

        unset($this->flagNotes[$linkId]);
        $this->notice = 'Unlinked scan flagged.';
        $this->dispatch('pending-qr-link-flagged', id: $linkId);
    }

    private function flag(PendingStudentLink $pendingLink, ?string $notes): void
    {
        $pendingLink->update([
            'status' => 'flagged',
            'flagged_by' => auth()->id(),
            'notes' => $notes,
            'flagged_at' => now(),
        ]);

        AuditLog::create([
            'target_id' => $pendingLink->id,
            'admin_id' => auth()->id(),
            'action' => 'flag-pending-student-link',
            'details' => [
                'event_id' => $pendingLink->event_id,
                'qr_code_value' => $pendingLink->qr_code_value,
                'organization_id' => $pendingLink->organization_id,
                'event_participation_scope_id' => $pendingLink->event_participation_scope_id,
                'reason' => $notes,
                'outcome' => 'flagged',
            ],
        ]);
    }

    public function unflagLink(string $linkId): void
    {
        $this->resetFeedback();

        $this->authorizePendingLinkAccess(
            PendingStudentLink::with(['participationScope', 'organization'])->findOrFail($linkId),
            auth()->user(),
        );

        $this->errorNotice = DB::transaction(function () use ($linkId): ?string {
            $link = PendingStudentLink::lockForUpdate()->findOrFail($linkId);

            if ($link->status !== 'flagged') {
                return 'Only flagged scans can be unflagged.';
            }

            // Only one pending row is allowed per code, event, and participation scope.
            $alreadyPending = PendingStudentLink::where('event_id', $link->event_id)
                ->where('event_participation_scope_id', $link->event_participation_scope_id)
                ->where('qr_code_value', $link->qr_code_value)
                ->where('status', 'pending')
                ->exists();
            if ($alreadyPending) {
                return 'This QR code is already in Pending for this event.';
            }

            AuditLog::create([
                'target_id' => $link->id,
                'admin_id' => auth()->id(),
                'action' => 'unflag-pending-student-link',
                'details' => [
                    'event_id' => $link->event_id,
                    'qr_code_value' => $link->qr_code_value,
                    'organization_id' => $link->organization_id,
                    'event_participation_scope_id' => $link->event_participation_scope_id,
                    'reason' => 'Flag removed for another review.',
                    'previous_flag_reason' => $link->notes,
                    'previously_flagged_by' => $link->flagged_by,
                    'outcome' => 'pending',
                ],
            ]);

            $link->update([
                'status' => 'pending',
                'flagged_by' => null,
                'flagged_at' => null,
                'notes' => null,
            ]);

            return null;
        });

        if ($this->errorNotice === null) {
            $this->notice = 'Scan returned to Pending.';
        }
    }

    public function render()
    {
        $this->authorizeDashboardAccess();

        $status = array_key_exists($this->status, self::STATUS_LABELS) ? $this->status : 'pending';

        return view('livewire.dashboard.pending-qr-links', [
            'pendingLinks' => $this->query($status === 'linked' ? 'resolved' : $status)->paginate(15),
            'selectedStatus' => $status,
            'statusLabels' => self::STATUS_LABELS,
            'reviewDays' => (int) config('services.eaes.unlinked_scan_review_days', 14),
        ]);
    }

    private function query(string $status): Builder
    {
        $matchingScans = RawScan::query()
            ->whereColumn('raw_scans.event_id', 'pending_student_links.event_id')
            ->whereColumn('raw_scans.qr_code_value', 'pending_student_links.qr_code_value')
            ->where(function (Builder $query): void {
                $query->whereNull('pending_student_links.event_participation_scope_id')
                    ->orWhereColumn('raw_scans.event_participation_scope_id', 'pending_student_links.event_participation_scope_id');
            });

        return $this->filteredQuery($status)
            ->with(['event', 'participationScope.organization', 'organization', 'rawScan'])
            ->addSelect([
                'scan_count' => (clone $matchingScans)->selectRaw('COUNT(*)'),
                'first_scanned_at' => (clone $matchingScans)->selectRaw('MIN(scanned_at)'),
                'last_scanned_at' => $matchingScans->selectRaw('MAX(scanned_at)'),
            ])
            ->withCasts([
                'scan_count' => 'integer',
                'first_scanned_at' => 'datetime',
                'last_scanned_at' => 'datetime',
            ])
            ->latest();
    }

    private function filteredQuery(string $status): Builder
    {
        $search = trim($this->search);

        $query = PendingStudentLink::query()
            ->where('status', $status)
            ->when($search !== '', function ($query) use ($search) {
                $needle = '%'.mb_strtolower($search).'%';
                $query->where(function ($inner) use ($needle) {
                    $inner->whereRaw('LOWER(qr_code_value) LIKE ?', [$needle])
                        ->orWhereHas('event', fn ($eventQuery) => $eventQuery->whereRaw('LOWER(title) LIKE ?', [$needle]))
                        ->orWhereHas('organization', function ($organizationQuery) use ($needle) {
                            $organizationQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(acronym) LIKE ?', [$needle]);
                        });
                });
            })
            ->when($this->source === 'manual', fn ($query) => $query->whereHas('rawScan', fn ($rawQuery) => $rawQuery->where('manual_entry', true)))
            ->when($this->source === 'scan', function ($query) {
                $query->where(function ($inner) {
                    $inner->whereDoesntHave('rawScan')
                        ->orWhereHas('rawScan', fn ($rawQuery) => $rawQuery->where('manual_entry', false));
                });
            });

        $this->applyPendingLinkTenantScope($query, auth()->user());

        return $query;
    }

    private function applyPendingLinkTenantScope($query, User $user): void
    {
        $scope = app(AdminScopeService::class)->forUser($user);
        $query->whereHas('event', fn ($events) => $events->visibleTo($scope));

        if (! $scope) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($scope->isSuperAdmin()) {
            return;
        }

        if ($scope->isUsgAdmin()) {
            $query->whereHas('organization', fn ($orgQuery) => $orgQuery->where('type', 'usg')->orWhere('id', $scope->organizationId));

            return;
        }

        if ($scope->isLsgAdmin()) {
            $query->whereHas('organization', fn ($orgQuery) => $orgQuery->where('college_id', $scope->collegeId));

            return;
        }

        if (! $scope->organizationId) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('organization_id', $scope->organizationId);
    }

    private function authorizePendingLinkAccess(PendingStudentLink $pendingLink, User $user): void
    {
        $scope = app(AdminScopeService::class)->forUser($user);
        abort_if($pendingLink->event?->isInternal() && ! $scope?->canAccessEvent($pendingLink->event), 403);

        if (! $scope) {
            abort(403, 'Access denied. No active admin assignment found.');
        }

        if ($scope->isSuperAdmin()) {
            return;
        }

        if ($pendingLink->participationScope && app(ParticipationScopeService::class)->canViewScope($user, $pendingLink->participationScope)) {
            return;
        }

        $targetOrg = $pendingLink->organization ?: Organization::findOrFail($pendingLink->organization_id);
        if (! $scope->canAccessOrganization($targetOrg)) {
            abort(403, $scope->isLsgAdmin()
                ? 'Access denied. LSG Admin restricted to college boundary.'
                : 'Access denied. Restricted to your organization boundary.');
        }
    }

    public function selectStudent(string $linkId, string $studentId): void
    {
        $student = User::find($studentId);
        if (! $student) {
            return;
        }

        $this->resetErrorBag("resolveStudentIds.{$linkId}");
        $this->resolveStudentIds[$linkId] = $student->id;
        $this->studentSearch[$linkId] = $this->studentLabel($student);
    }

    public function clearStudent(string $linkId): void
    {
        unset($this->resolveStudentIds[$linkId]);
        $this->studentSearch[$linkId] = '';
    }

    /**
     * Students the officer may link this scan to, matched by name, student ID, or email.
     *
     * @return list<array{id: string, label: string}>
     */
    public function studentOptions(string $linkId): array
    {
        $term = trim($this->studentSearch[$linkId] ?? '');
        if (mb_strlen($term) < 2 || filled($this->resolveStudentIds[$linkId] ?? null)) {
            return [];
        }

        $pendingLink = PendingStudentLink::with(['participationScope', 'organization'])->find($linkId);
        if (! $pendingLink) {
            return [];
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], mb_strtolower($term)).'%';

        return User::query()
            ->where('user_type', 'student')
            ->where(fn ($query) => $query
                ->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like])
                ->orWhereRaw('lower(coalesce(student_id_number, \'\')) like ?', [$like]))
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->filter(fn (User $student): bool => $this->canResolveStudentForPendingLink($pendingLink, $student, auth()->user()))
            ->take(8)
            ->map(fn (User $student): array => ['id' => $student->id, 'label' => $this->studentLabel($student)])
            ->values()
            ->all();
    }

    private function studentLabel(User $student): string
    {
        return collect([$student->name, $student->student_id_number, $student->email])->filter()->implode(' · ');
    }

    private function linkOrganizationName(PendingStudentLink $pendingLink): string
    {
        return $pendingLink->organization?->acronym
            ?? $pendingLink->organization?->name
            ?? 'this organization';
    }

    private function canResolveStudentForPendingLink(PendingStudentLink $pendingLink, User $student, User $admin): bool
    {
        return app(ParticipationScopeService::class)->canResolveStudentForPendingLink($pendingLink, $student, $admin);
    }

    private function authorizeDashboardAccess(): void
    {
        abort_unless(auth()->user()?->hasAnyRole([
            'Super Admin (OSA)',
            'USG Admin',
            'LSG Admin',
            'Society Admin',
            'Academic Unit Admin',
            'Office Event Admin',
            'HR Admin',
        ]), 403);
    }

    private function resetFeedback(): void
    {
        $this->notice = null;
        $this->errorNotice = null;
        $this->resetErrorBag();
    }
}
