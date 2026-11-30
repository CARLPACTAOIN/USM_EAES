<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventPermitVersion;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\EventWorkflowNotification;
use App\Support\EventEvaluationForm;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EventProposalDraftService
{
    private const RECOGNIZED_ORGANIZER_TYPES = [
        'society',
        'usg',
        'lsg',
        'academic_unit',
        'administrative_office',
        'non_academic_org',
        'hr_unit',
    ];

    private const PARENT_ORGANIZER_TYPES = [
        'usg',
        'lsg',
        'academic_unit',
        'administrative_office',
    ];

    public function __construct(
        private readonly ParticipationScopeService $participationScopes,
        private readonly EventSessionScheduleService $sessionSchedules,
        private readonly ProposalGovernanceService $governance,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, ?UploadedFile $proposalDocument, ?UploadedFile $confirmationDocument = null): Event
    {
        $data = $this->prepareDraftData($data);
        $this->assertOrganizerActivityRole($data);
        $organization = Organization::find($data['organization_id']);

        if (! $organization || ! in_array($organization->type, self::RECOGNIZED_ORGANIZER_TYPES, true)) {
            throw new DomainException('Select an active recognized organizer before creating a proposal.');
        }

        $this->validateParentEvent($data['parent_event_id']);

        $isHrEvent = $organization->type === 'hr_unit';
        $confirmationDocument = ! $isHrEvent && $data['location_type'] === 'off-campus'
            ? $confirmationDocument
            : null;
        $venueData = $this->venueData($data, $isHrEvent);
        $documentPath = $proposalDocument?->store('proposal-documents');
        $confirmationPath = $confirmationDocument?->store('venue-confirmations');

        $schoolYearId = $data['school_year_id'] ?? null;
        $schoolYear = $schoolYearId ? SchoolYear::find($schoolYearId) : null;
        $govContext = $this->governance->resolveGovernanceContext($organization, $actor, $schoolYear);
        $snapshots = $govContext['snapshots'];

        try {
            return DB::transaction(function () use ($actor, $confirmationDocument, $confirmationPath, $data, $documentPath, $govContext, $isHrEvent, $organization, $proposalDocument, $snapshots, $venueData): Event {
                $event = Event::create([
                    'organization_id' => $data['organization_id'],
                    'school_year_id' => $govContext['school_year_id'],
                    'department_id' => $data['department_id'] ?? $organization->department_id,
                    'parent_event_id' => $data['parent_event_id'],
                    'title' => $data['title'],
                    'event_domain' => $isHrEvent ? 'hr' : 'student_affairs',
                    'proposal_category' => $data['proposal_category'],
                    'status' => $isHrEvent ? Event::STATUS_APPROVED : Event::STATUS_DRAFT,
                    'college_name_snapshot' => $snapshots['college_name_snapshot'],
                    'department_name_snapshot' => $snapshots['department_name_snapshot'],
                    'program_name_snapshot' => $snapshots['program_name_snapshot'],
                    'organization_name_snapshot' => $snapshots['organization_name_snapshot'],
                    'proponent_name_snapshot' => $snapshots['proponent_name_snapshot'],
                    'proponent_user_id' => $snapshots['proponent_user_id'],
                    'org_head_user_id' => $snapshots['org_head_user_id'],
                    'dept_chair_user_id' => $snapshots['dept_chair_user_id'],
                    'college_dean_user_id' => $snapshots['college_dean_user_id'],
                    'governance_snapshots' => $snapshots,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'location_type' => $data['location_type'],
                    ...$venueData,
                    'venue_confirmation_office' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_office'] ?? null),
                    'venue_confirmation_date' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_date'] ?? null),
                    'venue_confirmation_reference_number' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_reference_number'] ?? null),
                    'venue_confirmation_document_path' => $isHrEvent ? null : $confirmationPath,
                    'venue_confirmation_document_original_name' => $isHrEvent ? null : $confirmationDocument?->getClientOriginalName(),
                    'target_demographics' => $data['target_demographics'],
                    'budget_allocations' => $data['budget_allocations'],
                    'proposal_document_path' => $documentPath,
                    'proposal_document_original_name' => $proposalDocument?->getClientOriginalName(),
                    'resolution_number' => $data['resolution_number'],
                ]);

                $this->replaceEventDays($event, $this->sessionSchedules->normalizeEventDays($data['event_days']));
                $packet = $this->syncCanonicalPacket($event, $actor, $data);
                $this->syncCanonicalAttachments($packet, $event, $actor);

                if ($data['evaluation_questions'] !== []) {
                    EventEvaluationForm::createForEvent(
                        $event,
                        $actor,
                        $data['evaluation_questions'],
                        'Evaluation - '.$event->title
                    );
                }

                $this->participationScopes->ensureOrganizerScope($event->fresh(['organization']));

                if ($confirmationPath) {
                    $this->auditEvidence($event, $actor, 'venue-confirmation-evidence-uploaded');
                }

                return $event->fresh(['eventDays', 'evaluationFormVersion', 'organization', 'venue']);
            });
        } catch (Throwable $exception) {
            if ($documentPath) {
                Storage::delete($documentPath);
            }

            if ($confirmationPath) {
                Storage::delete($confirmationPath);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Event $event, User $actor, array $data, ?UploadedFile $proposalDocument, ?UploadedFile $confirmationDocument = null): Event
    {
        $data = $this->prepareDraftData($data);
        $this->assertOrganizerActivityRole($data);
        $event->loadMissing('organization');

        if (! $event->organization) {
            throw new DomainException('The proposal organizer could not be resolved.');
        }

        $this->validateParentEvent($data['parent_event_id'], $event->id);

        $isHrEvent = $event->organization->type === 'hr_unit';
        $confirmationDocument = ! $isHrEvent && $data['location_type'] === 'off-campus'
            ? $confirmationDocument
            : null;
        $venueData = $this->venueData($data, $isHrEvent);
        $newDocumentPath = $proposalDocument?->store('proposal-documents');
        $newConfirmationPath = $confirmationDocument?->store('venue-confirmations');
        $oldDocumentPath = $event->proposal_document_path;
        $oldConfirmationPath = $event->venue_confirmation_document_path;
        $finalConfirmationPath = $data['location_type'] === 'off-campus'
            ? ($newConfirmationPath ?: $oldConfirmationPath)
            : null;

        try {
            $updatedEvent = DB::transaction(function () use ($actor, $confirmationDocument, $data, $event, $isHrEvent, $newConfirmationPath, $newDocumentPath, $oldConfirmationPath, $proposalDocument, $venueData): Event {
                $documentPath = $newDocumentPath ?: $event->proposal_document_path;
                $documentOriginalName = $proposalDocument
                    ? $proposalDocument->getClientOriginalName()
                    : $event->proposal_document_original_name;
                $confirmationPath = $data['location_type'] === 'off-campus'
                    ? ($newConfirmationPath ?: $event->venue_confirmation_document_path)
                    : null;
                $confirmationOriginalName = $confirmationDocument
                    ? $confirmationDocument->getClientOriginalName()
                    : ($data['location_type'] === 'off-campus'
                        ? $event->venue_confirmation_document_original_name
                        : null);

                $event->update([
                    'parent_event_id' => $data['parent_event_id'],
                    'title' => $data['title'],
                    'proposal_category' => $data['proposal_category'],
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'location_type' => $data['location_type'],
                    ...$venueData,
                    'venue_confirmation_office' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_office'] ?? null),
                    'venue_confirmation_date' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_date'] ?? null),
                    'venue_confirmation_reference_number' => $isHrEvent || $data['location_type'] !== 'off-campus' ? null : ($data['venue_confirmation_reference_number'] ?? null),
                    'venue_confirmation_document_path' => $isHrEvent ? null : $confirmationPath,
                    'venue_confirmation_document_original_name' => $isHrEvent ? null : $confirmationOriginalName,
                    'target_demographics' => $data['target_demographics'],
                    'budget_allocations' => $data['budget_allocations'],
                    'proposal_document_path' => $documentPath,
                    'proposal_document_original_name' => $documentOriginalName,
                    'resolution_number' => $data['resolution_number'],
                ]);

                $this->replaceEventDays($event, $this->sessionSchedules->normalizeEventDays($data['event_days']));
                $packet = $this->syncCanonicalPacket($event, $actor, $data);
                $this->syncCanonicalAttachments($packet, $event, $actor);

                if ($data['evaluation_questions'] !== []) {
                    EventEvaluationForm::createForEvent(
                        $event->fresh(),
                        $actor,
                        $data['evaluation_questions'],
                        'Evaluation - '.$event->title
                    );
                }

                $this->participationScopes->ensureOrganizerScope($event->fresh(['organization']))->update([
                    'ppa_status' => $this->participationScopes->ppaStatusFromEventStatus($event->status),
                    'ppa_softcopy_path' => $documentPath,
                    'ppa_softcopy_original_name' => $documentOriginalName,
                ]);

                if ($newConfirmationPath) {
                    $this->auditEvidence($event, $actor, $oldConfirmationPath ? 'venue-confirmation-evidence-replaced' : 'venue-confirmation-evidence-uploaded');
                }

                return $event->fresh(['eventDays', 'evaluationFormVersion', 'organization', 'venue']);
            });
        } catch (Throwable $exception) {
            if ($newDocumentPath) {
                Storage::delete($newDocumentPath);
            }

            if ($newConfirmationPath) {
                Storage::delete($newConfirmationPath);
            }

            throw $exception;
        }

        if ($newDocumentPath && $oldDocumentPath && $oldDocumentPath !== $newDocumentPath && ! $this->isVersionedFile($oldDocumentPath, 'ppa_document_path')) {
            Storage::delete($oldDocumentPath);
        }

        if ($oldConfirmationPath && $oldConfirmationPath !== $finalConfirmationPath && ! $this->isVersionedFile($oldConfirmationPath, 'confirmation_document_path')) {
            Storage::delete($oldConfirmationPath);
        }

        return $updatedEvent;
    }

    private function validateParentEvent(?string $parentEventId, ?string $eventId = null): void
    {
        if (! $parentEventId) {
            return;
        }

        if ($parentEventId === $eventId) {
            throw new DomainException('A proposal cannot be linked to itself as a parent permit.');
        }

        $parentEvent = Event::with('organization')->find($parentEventId);

        if (! $parentEvent) {
            throw new DomainException('The selected parent permit is invalid.');
        }

        if (! in_array($parentEvent->organization?->type, self::PARENT_ORGANIZER_TYPES, true)) {
            throw new DomainException('Sub-events can only be linked to USG or LSG parent events.');
        }
    }

    /**
     * @param  list<array{date: string, start_time: string, end_time: string, sessions?: list<array<string, mixed>>}>  $eventDays
     */
    private function replaceEventDays(Event $event, array $eventDays): void
    {
        $event->eventDays()->delete();

        foreach ($eventDays as $index => $dayData) {
            $eventDay = EventDay::create([
                'event_id' => $event->id,
                'day_number' => $index + 1,
                'date' => $dayData['date'],
                'start_time' => $dayData['start_time'],
                'end_time' => $dayData['end_time'],
            ]);

            $this->sessionSchedules->replaceSessions($eventDay, $dayData['sessions']);
        }
    }

    /** @param array<string, mixed> $data
     * @return array{venue_id: ?string, location_details: ?string}
     */
    private function venueData(array $data, bool $isHrEvent): array
    {
        if ($isHrEvent) {
            return ['venue_id' => null, 'location_details' => $data['location_details']];
        }

        if ($data['location_type'] === 'online') {
            if (filled($data['venue_id'] ?? null)) {
                throw new DomainException('Online proposals must not reference a campus venue.');
            }

            return ['venue_id' => null, 'location_details' => $data['location_details']];
        }

        if ($data['location_type'] === 'off-campus') {
            if (filled($data['venue_id'] ?? null)) {
                throw new DomainException('Off-campus proposals must not reference a campus venue.');
            }

            return ['venue_id' => null, 'location_details' => $data['location_details']];
        }

        if (blank($data['venue_id'] ?? null)) {
            return ['venue_id' => null, 'location_details' => $data['location_details']];
        }

        $venue = Venue::active()->find($data['venue_id']);
        if (! $venue) {
            throw new DomainException('Select an active on-campus venue from the catalog.');
        }

        return ['venue_id' => $venue->id, 'location_details' => $venue->displayName()];
    }

    private function isVersionedFile(string $path, string $column): bool
    {
        return EventPermitVersion::where($column, $path)->exists();
    }

    private function auditEvidence(Event $event, User $actor, string $action): void
    {
        AuditLog::create([
            'target_id' => $event->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => ['event_id' => $event->id],
        ]);

        $actor->notify(new EventWorkflowNotification([
            'notification_key' => $action.':'.$event->id.':'.now()->timestamp,
            'kind' => $action,
            'event_id' => $event->id,
            'event_title' => $event->title,
            'title' => $action === 'venue-confirmation-evidence-replaced' ? 'Venue evidence replaced' : 'Venue evidence uploaded',
            'body' => 'Confirmation evidence was saved for '.$event->title.'.',
            'action_label' => 'Open Event Proposals',
            'action_url' => route('dashboard.events'),
            'severity' => 'info',
            'needs_action' => false,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareDraftData(array $data): array
    {
        $startDate = $this->blankToNull($data['start_date'] ?? null) ?: today()->toDateString();
        $data['title'] = $this->blankToNull($data['title'] ?? null) ?: 'Untitled PPA Draft';
        $data['proposal_category'] = $this->blankToNull($data['proposal_category'] ?? null);
        $data['start_date'] = $startDate;
        $data['end_date'] = $this->blankToNull($data['end_date'] ?? null) ?: $startDate;
        $data['location_type'] = $this->blankToNull($data['location_type'] ?? null) ?: 'on-campus';
        $data['target_demographics'] = is_array($data['target_demographics'] ?? null) ? $data['target_demographics'] : [];
        $data['budget_allocations'] = is_array($data['budget_allocations'] ?? null) ? $data['budget_allocations'] : [];
        $data['packet_event_days'] = is_array($data['event_days'] ?? null) ? $data['event_days'] : [];
        $data['event_days'] = $this->completeEventDays($data['packet_event_days']);
        $data['evaluation_questions'] = is_array($data['evaluation_questions'] ?? null) ? $data['evaluation_questions'] : [];

        return $data;
    }

    /**
     * @param  array<int, mixed>  $eventDays
     * @return list<array<string, mixed>>
     */
    private function completeEventDays(array $eventDays): array
    {
        return collect($eventDays)
            ->filter(fn (mixed $day): bool => is_array($day)
                && (
                    filled($day['date'] ?? null)
                    || filled($day['start_time'] ?? null)
                    || filled($day['end_time'] ?? null)
                    || collect($day['sessions'] ?? [])->contains(fn (mixed $session): bool => is_array($session)
                        && (
                            filled($session['name'] ?? null)
                            || filled($session['start_time'] ?? null)
                            || filled($session['end_time'] ?? null)
                        ))
                ))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCanonicalPacket(Event $event, User $actor, array $data): CanonicalPpaPacket
    {
        $event->loadMissing('organization');

        $packet = $data['canonical_packet'] ?? [];
        $existingPacket = $event->canonicalPpaPacket()->first();
        $usesRosterProponent = $event->usesRosterProponent();
        if ($usesRosterProponent) {
            $packet['proponent_name'] = $existingPacket ? $existingPacket->proponent_name : $event->proponent_name_snapshot;
            $packet['proponent_position'] = $existingPacket ? $existingPacket->proponent_position : data_get($event->governance_snapshots, 'metadata.proponent_position');
            $packet['proponent_email'] = $existingPacket ? $existingPacket->proponent_email : data_get($event->governance_snapshots, 'metadata.proponent_email');
            $data['canonical_packet'] = $packet;
        }
        $target = $data['target_demographics'] ?? [];
        $budget = $data['budget_allocations'] ?? [];

        return $event->canonicalPpaPacket()->updateOrCreate(
            [
                'event_id' => $event->id,
                'event_participation_scope_id' => null,
            ],
            [
                'activity_role' => $this->normalizeActivityRole($packet['activity_role'] ?? ($data['activity_role'] ?? null)),
                'proposal_category' => $data['proposal_category'],
                'title' => $data['title'],
                'proponent_name' => $usesRosterProponent ? $packet['proponent_name'] : ($this->blankToNull($packet['proponent_name'] ?? null) ?: ($event->proponent_name_snapshot ?: $actor->name)),
                'proponent_position' => $usesRosterProponent ? $packet['proponent_position'] : $this->blankToNull($packet['proponent_position'] ?? null),
                'proponent_organization' => $this->blankToNull($packet['proponent_organization'] ?? null) ?: $event->organization?->name,
                'proponent_email' => $usesRosterProponent ? $packet['proponent_email'] : ($this->blankToNull($packet['proponent_email'] ?? null) ?: $actor->email),
                'proponent_contact_number' => $this->blankToNull($packet['proponent_contact_number'] ?? null),
                'implementing_office' => $this->blankToNull($target['implementing_office'] ?? null),
                'collaborating_office' => $this->blankToNull($target['collaborating_office'] ?? null),
                'source_of_fund' => $this->blankToNull($budget['source_of_fund'] ?? null),
                'budget_cost' => $this->decimalOrNull($budget['budget_cost'] ?? null),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'location_type' => $data['location_type'],
                'venue_id' => $event->venue_id,
                'location_details' => $this->blankToNull($event->location_details),
                'venue_confirmation_office' => $this->blankToNull($data['venue_confirmation_office'] ?? null),
                'venue_confirmation_date' => $this->blankToNull($data['venue_confirmation_date'] ?? null),
                'venue_confirmation_reference_number' => $this->blankToNull($data['venue_confirmation_reference_number'] ?? null),
                'venue_confirmation_document_path' => $this->blankToNull($event->venue_confirmation_document_path),
                'venue_confirmation_document_original_name' => $this->blankToNull($event->venue_confirmation_document_original_name),
                'rationale' => $this->blankToNull($packet['rationale'] ?? null),
                'general_objective' => $this->blankToNull($packet['general_objective'] ?? null),
                'specific_objectives' => $this->normalizeList($packet['specific_objectives'] ?? []),
                'methodology' => $this->blankToNull($packet['methodology'] ?? null),
                'major_activities' => $this->normalizeList($packet['major_activities'] ?? []),
                'program_activities' => $this->normalizeProgramActivities($packet['program_activities'] ?? [], $data),
                'expected_output' => $this->blankToNull($packet['expected_output'] ?? null),
                'beneficiaries' => $this->blankToNull($packet['beneficiaries'] ?? ($target['target_participants'] ?? null)),
                'budget_breakdown' => $this->normalizeBudgetBreakdown($packet['budget_breakdown'] ?? [], $budget),
                'schedule_summary' => $this->scheduleSummary($data),
                'venue_summary' => $this->venueSummary($data),
                'prepared_by_user_id' => $existingPacket ? $existingPacket->prepared_by_user_id : $actor->id,
            ]
        );
    }

    private function syncCanonicalAttachments(CanonicalPpaPacket $packet, Event $event, User $actor): void
    {
        $this->syncCanonicalAttachment(
            packet: $packet,
            type: CanonicalPpaAttachment::TYPE_PROPOSAL,
            path: $event->proposal_document_path,
            originalName: $event->proposal_document_original_name,
            actor: $actor,
        );

        $this->syncCanonicalAttachment(
            packet: $packet,
            type: CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION,
            path: $event->location_type === 'off-campus' ? $event->venue_confirmation_document_path : null,
            originalName: $event->location_type === 'off-campus' ? $event->venue_confirmation_document_original_name : null,
            actor: $actor,
        );
    }

    private function syncCanonicalAttachment(
        CanonicalPpaPacket $packet,
        string $type,
        ?string $path,
        ?string $originalName,
        User $actor,
    ): void {
        $query = $packet->attachments()->where('attachment_type', $type);

        if (blank($path)) {
            $query->delete();

            return;
        }

        $packet->attachments()->updateOrCreate(
            ['attachment_type' => $type],
            [
                'path' => $path,
                'original_name' => $originalName ?: basename($path),
                'mime_type' => Storage::exists($path) ? Storage::mimeType($path) : null,
                'size_bytes' => Storage::exists($path) ? Storage::size($path) : null,
                'uploaded_by_user_id' => $actor->id,
            ]
        );
    }

    private function assertOrganizerActivityRole(array $data): void
    {
        $role = $data['canonical_packet']['activity_role'] ?? ($data['activity_role'] ?? null);

        if ($role !== null && (string) $role === CanonicalPpaPacket::ROLE_PARTICIPANT) {
            throw new DomainException('Participant packets cannot be created from organizer proposal paths. Participant packets must come from an invited event participation scope.');
        }
    }

    private function normalizeActivityRole(mixed $value): string
    {
        if ($value === null || $value === '') {
            return CanonicalPpaPacket::ROLE_ORGANIZER;
        }

        $value = (string) $value;

        if ($value === CanonicalPpaPacket::ROLE_PARTICIPANT) {
            throw new DomainException('Participant packets cannot be created from organizer proposal paths. Participant packets must come from an invited event participation scope.');
        }

        return in_array($value, [
            CanonicalPpaPacket::ROLE_ORGANIZER,
            CanonicalPpaPacket::ROLE_CO_ORGANIZER,
        ], true)
            ? $value
            : CanonicalPpaPacket::ROLE_ORGANIZER;
    }

    private function blankToNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function decimalOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @return list<string>
     */
    private function normalizeList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\r\n|\r|\n/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->map(fn (mixed $item): string => trim((string) $item))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{date: string, time: string, activity: string, person_in_charge: ?string}>
     */
    private function normalizeProgramActivities(mixed $value, array $data): array
    {
        if (is_array($value) && $value !== []) {
            return collect($value)
                ->map(fn (mixed $activity): array => [
                    'date' => (string) data_get($activity, 'date', ''),
                    'time' => (string) data_get($activity, 'time', ''),
                    'activity' => (string) data_get($activity, 'activity', ''),
                    'person_in_charge' => $this->blankToNull(data_get($activity, 'person_in_charge')),
                ])
                ->filter(fn (array $activity): bool => filled($activity['date']) || filled($activity['time']) || filled($activity['activity']) || filled($activity['person_in_charge']))
                ->values()
                ->all();
        }

        return collect($data['event_days'] ?? [])
            ->map(fn (array $day): array => [
                'date' => (string) ($day['date'] ?? ''),
                'time' => trim(($day['start_time'] ?? '').' - '.($day['end_time'] ?? '')),
                'activity' => (string) $data['title'],
                'person_in_charge' => $this->blankToNull(data_get($data, 'canonical_packet.proponent_name')),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $budget
     * @return list<array{item: string, amount: ?string}>
     */
    private function normalizeBudgetBreakdown(mixed $value, array $budget): array
    {
        if (is_array($value) && $value !== []) {
            return collect($value)
                ->map(fn (mixed $item): array => [
                    'item' => (string) data_get($item, 'item', ''),
                    'amount' => $this->decimalOrNull(data_get($item, 'amount')),
                ])
                ->filter(fn (array $item): bool => filled($item['item']) || filled($item['amount']))
                ->values()
                ->all();
        }

        $amount = $this->decimalOrNull($budget['budget_cost'] ?? null);

        return $amount === null
            ? []
            : [[
                'item' => 'Overall total',
                'amount' => $amount,
            ]];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scheduleSummary(array $data): array
    {
        return [
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'event_days' => $data['packet_event_days'] ?? $data['event_days'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function venueSummary(array $data): array
    {
        return [
            'location_type' => $data['location_type'],
            'venue_id' => $data['venue_id'] ?? null,
            'location_details' => $data['location_details'] ?? null,
            'confirmation_office' => $data['venue_confirmation_office'] ?? null,
            'confirmation_date' => $data['venue_confirmation_date'] ?? null,
            'confirmation_reference_number' => $data['venue_confirmation_reference_number'] ?? null,
            'confirmation_document_path' => $data['venue_confirmation_document_path'] ?? null,
        ];
    }
}
