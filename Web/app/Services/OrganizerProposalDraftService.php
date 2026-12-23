<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\User;
use App\Models\Venue;
use App\Support\EventEvaluationForm;
use App\Support\VenueConfirmationEvidence;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrganizerProposalDraftService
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

    /** @var list<string> */
    private const EVENT_FIELDS = [
        'title',
        'proposal_category',
        'start_date',
        'end_date',
        'location_type',
        'location_details',
        'venue_id',
        'venue_confirmation_office',
        'venue_confirmation_date',
        'venue_confirmation_reference_number',
        'target_demographics',
        'budget_allocations',
        'resolution_number',
    ];

    /** @var list<string> */
    private const PACKET_FIELDS = [
        'proposal_category',
        'title',
        'proponent_name',
        'proponent_position',
        'proponent_organization',
        'proponent_email',
        'proponent_contact_number',
        'implementing_office',
        'collaborating_office',
        'source_of_fund',
        'budget_cost',
        'start_date',
        'end_date',
        'location_type',
        'venue_id',
        'location_details',
        'venue_confirmation_office',
        'venue_confirmation_date',
        'venue_confirmation_reference_number',
        'rationale',
        'general_objective',
        'specific_objectives',
        'methodology',
        'major_activities',
        'program_activities',
        'expected_output',
        'beneficiaries',
        'delegate_count',
        'budget_breakdown',
        'schedule_summary',
        'venue_summary',
    ];

    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly ProposalGovernanceService $governance,
        private readonly EventSessionScheduleService $schedules,
    ) {}

    /** A draft this person opened in the last day and never changed, so repeated clicks do not pile up drafts. */
    private function recentBlankDraft(Organization $organization, User $actor, string $schoolYearId): ?Event
    {
        return Event::query()
            ->where('organization_id', $organization->id)
            ->where('school_year_id', $schoolYearId)
            ->where('status', Event::STATUS_DRAFT)
            ->whereNull('title')
            ->whereNull('start_date')
            ->where('created_at', '>=', now()->subDay())
            ->whereColumn('updated_at', 'created_at')
            ->whereHas('canonicalPpaPacket', fn ($packet) => $packet
                ->where('prepared_by_user_id', $actor->id)
                ->whereColumn('updated_at', 'created_at')
                ->whereDoesntHave('attachments'))
            ->with(['canonicalPpaPacket.preparedBy', 'organization', 'schoolYear'])
            ->latest()
            ->first();
    }

    /**
     * A postponed event starts over as a new draft: same content, but no dates, venue, or files,
     * because those need fresh confirmation and approval.
     */
    public function startFromCancelled(Event $cancelled, User $actor): Event
    {
        $this->authorize($cancelled, $actor);
        if (! $cancelled->isCancelled()) {
            throw new DomainException('Only a cancelled event can be copied to a new draft.');
        }

        $cancelled->loadMissing('canonicalPpaPacket');

        return DB::transaction(function () use ($cancelled, $actor): Event {
            $draft = $this->start($actor);
            $draft->update(Arr::only($cancelled->getAttributes(), ['title', 'proposal_category', 'location_type']) + [
                'target_demographics' => ['evaluation_questions' => EventEvaluationForm::editableQuestions($cancelled)]
                    + Arr::except($cancelled->target_demographics ?? [], ['event_days', 'evaluation_questions']),
                'budget_allocations' => $cancelled->budget_allocations,
            ]);

            if ($source = $cancelled->canonicalPpaPacket) {
                $draft->canonicalPpaPacket->update(collect(self::PACKET_FIELDS)
                    ->reject(fn (string $field): bool => str_starts_with($field, 'proponent_') || str_starts_with($field, 'venue_')
                        || in_array($field, ['start_date', 'end_date', 'location_details', 'schedule_summary'], true))
                    ->mapWithKeys(fn (string $field): array => [$field => $source->{$field}])
                    ->all());
            }

            AuditLog::create([
                'target_id' => $draft->id,
                'admin_id' => $actor->id,
                'action' => 'proposal-draft-copied',
                'details' => ['event_id' => $draft->id, 'copied_from_event_id' => $cancelled->id],
            ]);

            return $draft->fresh();
        });
    }

    public function start(User $actor): Event
    {
        $organization = $this->authorizedOrganization($actor);
        $context = $this->governance->resolveGovernanceContext($organization, $actor);

        if (! $context['school_year_id']) {
            throw new DomainException('An active School Year is required before starting a proposal draft.');
        }

        return DB::transaction(function () use ($actor, $context, $organization): Event {
            if ($blank = $this->recentBlankDraft($organization, $actor, $context['school_year_id'])) {
                return $blank;
            }

            $snapshots = $context['snapshots'];
            $event = Event::create([
                'organization_id' => $organization->id,
                'school_year_id' => $context['school_year_id'],
                'department_id' => $context['department']?->id,
                'event_domain' => $organization->type === 'hr_unit' ? 'hr' : 'student_affairs',
                'status' => Event::STATUS_DRAFT,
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
            ]);

            $event->canonicalPpaPacket()->create([
                'activity_role' => CanonicalPpaPacket::ROLE_ORGANIZER,
                'proponent_name' => $context['proponent']?->name ?? $actor->name,
                'proponent_position' => $event->usesRosterProponent() ? data_get($snapshots, 'metadata.proponent_position') : null,
                'proponent_organization' => $organization->name,
                'proponent_email' => $context['proponent']?->email ?? $actor->email,
                'prepared_by_user_id' => $actor->id,
            ]);

            return $event->fresh(['canonicalPpaPacket.preparedBy', 'organization', 'schoolYear']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Event $event, User $actor, array $data): Event
    {
        $this->authorize($event, $actor);

        return DB::transaction(function () use ($actor, $data, $event): Event {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if (! in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true)) {
                throw new DomainException('Only draft or revision-requested proposals can be autosaved.');
            }

            $eventUpdates = $this->eventUpdates($data);

            if (array_key_exists('location_type', $eventUpdates)) {
                $locType = $eventUpdates['location_type'];
                if ($locType === 'off-campus' || $locType === 'online') {
                    $eventUpdates['venue_id'] = null;
                }
            }

            if (array_key_exists('venue_id', $eventUpdates) && $eventUpdates['venue_id']) {
                $venue = Venue::selectable()->with('building')->find($eventUpdates['venue_id']);
                if (! $venue) {
                    throw ValidationException::withMessages(['venue_id' => 'Select an active on-campus venue from the catalog.']);
                }
                // Details typed for the previous space survive a change of space; the filled-in venue name does not.
                $keepsTypedDetails = ! array_key_exists('location_details', $eventUpdates)
                    && $event->venue
                    && filled($event->location_details)
                    && $event->location_details !== $event->venue->displayName();
                if (! $keepsTypedDetails && empty($eventUpdates['location_details'])) {
                    $eventUpdates['location_details'] = $venue->displayName();
                }
            }

            if (Arr::has($data, 'evaluation_questions')) {
                $demographics = $eventUpdates['target_demographics'] ?? ($event->target_demographics ?? []);
                $demographics['evaluation_questions'] = $data['evaluation_questions'];
                $eventUpdates['target_demographics'] = $demographics;
            }
            $scheduleChanged = Arr::has($data, 'event_days') && $data['event_days'] != $this->schedules->proposalDays($event);
            if ($scheduleChanged) {
                $demographics = $eventUpdates['target_demographics'] ?? ($event->target_demographics ?? []);
                $demographics['event_days'] = $data['event_days'];
                $eventUpdates['target_demographics'] = $demographics;
            }

            // Handle file uploads for event:
            if (isset($data['proposal_document']) && $data['proposal_document'] instanceof UploadedFile) {
                $file = $data['proposal_document'];
                $path = $file->store('events/proposals');
                $eventUpdates['proposal_document_path'] = $path;
                $eventUpdates['proposal_document_original_name'] = $file->getClientOriginalName();
            } elseif ($this->booleanFlag($data, 'clear_proposal_document')) {
                if ($event->proposal_document_path) {
                    Storage::delete($event->proposal_document_path);
                }
                $eventUpdates['proposal_document_path'] = null;
                $eventUpdates['proposal_document_original_name'] = null;
            }

            $packet = $event->canonicalPpaPacket()->firstOrFail();
            $locationType = array_key_exists('location_type', $eventUpdates) ? $eventUpdates['location_type'] : $event->location_type;

            if ($locationType !== 'off-campus') {
                VenueConfirmationEvidence::discardAfterCommit($event, $packet);
                $eventUpdates = array_replace($eventUpdates, VenueConfirmationEvidence::EMPTY_ATTRIBUTES);
            } elseif (isset($data['venue_confirmation_document']) && $data['venue_confirmation_document'] instanceof UploadedFile) {
                VenueConfirmationEvidence::discardAfterCommit($event, $packet);
                $file = $data['venue_confirmation_document'];
                $path = $file->store('events/venue-confirmations');
                $eventUpdates['venue_confirmation_document_path'] = $path;
                $eventUpdates['venue_confirmation_document_original_name'] = $file->getClientOriginalName();
            } elseif ($this->booleanFlag($data, 'clear_venue_confirmation_document')) {
                VenueConfirmationEvidence::discardAfterCommit($event, $packet);
                $eventUpdates['venue_confirmation_document_path'] = null;
                $eventUpdates['venue_confirmation_document_original_name'] = null;
            }

            if ($eventUpdates !== []) {
                $event->update($eventUpdates);
            }

            $packetUpdates = $this->packetUpdates($data, $eventUpdates);
            if ($locationType !== 'off-campus') {
                $packetUpdates['venue_summary'] = VenueConfirmationEvidence::withoutConfirmation(
                    array_key_exists('venue_summary', $packetUpdates) ? $packetUpdates['venue_summary'] : $packet->venue_summary,
                );
            }
            if ($scheduleChanged) {
                $packetUpdates['schedule_summary'] = [
                    'start_date' => $event->start_date?->toDateString(),
                    'end_date' => $event->end_date?->toDateString(),
                    'event_days' => $data['event_days'],
                ];
            }
            if ($event->usesRosterProponent()) {
                unset($packetUpdates['proponent_name'], $packetUpdates['proponent_email'], $packetUpdates['proponent_position']);
            }

            if (array_key_exists('venue_confirmation_document_path', $eventUpdates)) {
                $packetUpdates['venue_confirmation_document_path'] = $eventUpdates['venue_confirmation_document_path'];
                $packetUpdates['venue_confirmation_document_original_name'] = $eventUpdates['venue_confirmation_document_original_name'];
            }

            if (isset($data['supporting_document']) && $data['supporting_document'] instanceof UploadedFile) {
                $file = $data['supporting_document'];
                $path = $file->store('events/supporting');
                $packetUpdates['supporting_document_path'] = $path;
                $packetUpdates['supporting_document_original_name'] = $file->getClientOriginalName();
            } elseif ($this->booleanFlag($data, 'clear_supporting_document')) {
                if ($packet->supporting_document_path) {
                    Storage::delete($packet->supporting_document_path);
                }
                $packetUpdates['supporting_document_path'] = null;
                $packetUpdates['supporting_document_original_name'] = null;
            }

            if ($packetUpdates !== []) {
                $packet->update($packetUpdates);
            }

            $this->syncCanonicalAttachments($packet, $event, $actor);

            return $event->fresh([
                'canonicalPpaPacket.attachments.uploadedBy',
                'canonicalPpaPacket.preparedBy',
                'canonicalPpaPacket.venue',
                'organization',
                'schoolYear',
                'venue',
            ]);
        });
    }

    public function view(Event $event, User $actor): Event
    {
        $this->authorize($event, $actor);

        return $event->load([
            'canonicalPpaPacket.attachments.uploadedBy',
            'canonicalPpaPacket.preparedBy',
            'canonicalPpaPacket.venue',
            'organization',
            'schoolYear',
            'venue',
        ]);
    }

    public function canDelete(Event $event, User $actor): bool
    {
        try {
            $this->authorizeDeletion($event, $actor);
        } catch (AuthorizationException) {
            return false;
        }

        return $this->draftDeletionError($event) === null;
    }

    public function delete(Event $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor): void {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $this->authorizeDeletion($event, $actor);

            if ($error = $this->draftDeletionError($event)) {
                throw ValidationException::withMessages(['delete_draft' => $error]);
            }

            $packet = $event->canonicalPpaPacket;
            VenueConfirmationEvidence::discardUnreferencedAfterCommit(collect([
                $event->proposal_document_path,
                $event->venue_confirmation_document_path,
                $packet?->supporting_document_path,
                $packet?->venue_confirmation_document_path,
                ...($packet?->attachments()->pluck('path')->all() ?? []),
                ...$event->organizerParticipationScope()->pluck('ppa_softcopy_path')->all(),
            ]));

            AuditLog::create([
                'target_id' => $event->id,
                'admin_id' => $actor->id,
                'action' => 'delete-organizer-proposal-draft',
                'details' => [
                    'event_id' => $event->id,
                    'title' => $event->title,
                    'organization_id' => $event->organization_id,
                    'organization' => $event->organization?->name,
                    'reason' => 'draft deleted',
                ],
            ]);

            // The event cascades to its organizer packet, attachments, schedule, scope and unlocked evaluation form drafts.
            $event->delete();
        });
    }

    private function authorizeDeletion(Event $event, User $actor): void
    {
        $this->authorize($event, $actor);

        if ($event->usesRosterProponent()
            && ! $this->governance->activeOfficers($event->organization, $event->schoolYear, 'proponent')->contains('user_id', $actor->id)) {
            throw new AuthorizationException('Only a verified President or Secretary can delete this proposal draft.');
        }
    }

    private function draftDeletionError(Event $event): ?string
    {
        $scopes = DB::table('event_participation_scopes')->where('event_id', $event->id);

        // The organizer scope and audit log can independently record submission. Revision cycles descend from the run.
        if ($event->status !== Event::STATUS_DRAFT || $event->submitted_at !== null
            || $event->permit_version > 0 || $event->pending_venue_amendment_reason !== null
            || DB::table('proposal_workflow_runs')->where('event_id', $event->id)->exists()
            || DB::table('approval_trails')->where('proposal_id', $event->id)->exists()
            || DB::table('event_permit_versions')->where('event_id', $event->id)->exists()
            || AuditLog::where('target_id', $event->id)->whereIn('action', [
                'event-proposal-submitted', 'venue-amendment-submitted', 'event-proposal-approved',
                'venue-amendment-initiated', 'venue-amendment-approved', 'permit-version-created', 'permit-version-superseded',
            ])->exists()
            || (clone $scopes)->where('participation_role', EventParticipationScope::ROLE_ORGANIZER)
                ->where(fn ($query) => $query->whereNotNull('submitted_at')
                    ->orWhereNotNull('submitted_by')->orWhereNotNull('reviewed_at')->orWhereNotNull('approved_at')
                    ->orWhereNotIn('ppa_status', [EventParticipationScope::PPA_DRAFT, EventParticipationScope::PPA_NOT_REQUIRED]))
                ->exists()) {
            return 'Only drafts that have never been submitted can be deleted.';
        }

        if ((clone $scopes)->where(fn ($query) => $query
            ->where('participation_role', '!=', EventParticipationScope::ROLE_ORGANIZER)
            ->orWhereNull('organization_id')->orWhere('organization_id', '!=', $event->organization_id))->exists()
            || $event->participantPpaPackets()->exists()
            || $event->canonicalPpaPacket?->activity_role === CanonicalPpaPacket::ROLE_PARTICIPANT) {
            return 'This draft has participant scopes or packets. Eventia keeps their invitation and proposal records.';
        }

        $scopeIds = (clone $scopes)->select('id');
        $formVersions = DB::table('evaluation_form_versions')->where('event_id', $event->id);

        if ($event->parent_event_id || Event::where('parent_event_id', $event->id)->exists()
            || DB::table('event_participation_scopes')->where('linked_event_id', $event->id)->orWhereIn('parent_scope_id', $scopeIds)->exists()
            || DB::table('participant_permit_versions')->whereIn('event_participation_scope_id', $scopeIds)->exists()
            || (clone $formVersions)->whereNotNull('locked_at')->exists()
            || Event::where('id', '!=', $event->id)->whereIn('evaluation_form_version_id', (clone $formVersions)->select('id'))->exists()
            || DB::table('evaluations')->whereIn('evaluation_form_version_id', (clone $formVersions)->select('id'))->exists()
            || DB::table('canonical_ppa_packets')->whereIn('event_participation_scope_id', $scopeIds)->exists()
            || DB::table('notifications')->where('data->event_id', $event->id)
                ->orWhereIn('data->participation_scope_id', (clone $scopes)->pluck('id'))->exists()) {
            return 'This draft has linked records that must be preserved.';
        }

        foreach (['raw_scans', 'attendance_records', 'evaluations', 'pending_student_links', 'event_scanner_assignments', 'scanner_sessions', 'email_deliveries', 'permit_copy_owners'] as $table) {
            if (DB::table($table)->where('event_id', $event->id)->exists()) {
                return 'This draft has linked records that must be preserved.';
            }
        }

        return null;
    }

    private function authorize(Event $event, User $actor): void
    {
        $organization = $this->authorizedOrganization($actor);

        if ($event->organization_id !== $organization->id || ! $this->adminScopes->forUser($actor)?->matchesEventSchoolYear($event)) {
            throw new AuthorizationException('This proposal draft is outside your organizer scope.');
        }
    }

    /** @param array<string, mixed> $data */
    private function booleanFlag(array $data, string $key): bool
    {
        return filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function canCreateInternal(User $actor): bool
    {
        $scope = $this->adminScopes->forUser($actor);

        return $actor->can('create-proposals') && $scope?->internalYearId()
            && $scope->organization?->type !== 'hr_unit'
            && in_array($scope->organization?->type, self::RECOGNIZED_ORGANIZER_TYPES, true);
    }

    public function authorizedOrganization(User $actor): Organization
    {
        if (! $actor->can('create-proposals') || $actor->hasRole('Super Admin (OSA)')) {
            throw new AuthorizationException('Only an authorized organizer can manage proposal drafts.');
        }

        $organization = $this->adminScopes->forUser($actor)?->organization;

        if (! $organization || ! in_array($organization->type, self::RECOGNIZED_ORGANIZER_TYPES, true)) {
            throw new AuthorizationException('An active recognized organizer context is required to manage proposal drafts.');
        }

        return $organization;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function eventUpdates(array $data): array
    {
        $updates = [];

        foreach (self::EVENT_FIELDS as $field) {
            if (Arr::has($data, $field)) {
                $updates[$field] = $this->normalize($field, $data[$field]);
            } elseif (in_array($field, [
                'start_date', 'end_date', 'location_type', 'location_details', 'venue_id',
                'venue_confirmation_office', 'venue_confirmation_date', 'venue_confirmation_reference_number',
            ], true) && Arr::has($data, 'canonical_packet.'.$field)) {
                $updates[$field] = $this->normalize($field, data_get($data, 'canonical_packet.'.$field));
            }
        }

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $eventUpdates
     * @return array<string, mixed>
     */
    private function packetUpdates(array $data, array $eventUpdates): array
    {
        $packet = is_array($data['canonical_packet'] ?? null) ? $data['canonical_packet'] : [];

        if (Arr::has($packet, 'activity_role') || Arr::has($data, 'activity_role')) {
            throw new DomainException('The organizer packet role cannot be changed from the proposal draft path.');
        }

        $updates = [];

        foreach (self::PACKET_FIELDS as $field) {
            if (Arr::has($packet, $field)) {
                $updates[$field] = $this->normalize($field, $packet[$field]);
            } elseif (Arr::has($data, $field)) {
                $updates[$field] = $this->normalize($field, $data[$field]);
            }
        }

        foreach (['title', 'proposal_category', 'start_date', 'end_date', 'location_type', 'venue_id', 'location_details', 'venue_confirmation_office', 'venue_confirmation_date', 'venue_confirmation_reference_number'] as $field) {
            if (array_key_exists($field, $eventUpdates)) {
                $updates[$field] = $eventUpdates[$field];
            }
        }

        return $updates;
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
            path: $event->location_type === 'off-campus' ? ($event->venue_confirmation_document_path ?? $packet->venue_confirmation_document_path) : null,
            originalName: $event->location_type === 'off-campus' ? ($event->venue_confirmation_document_original_name ?? $packet->venue_confirmation_document_original_name) : null,
            actor: $actor,
        );

        $this->syncCanonicalAttachment(
            packet: $packet,
            type: CanonicalPpaAttachment::TYPE_SUPPORTING,
            path: $packet->supporting_document_path,
            originalName: $packet->supporting_document_original_name,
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

    private function normalize(string $field, mixed $value): mixed
    {
        if (in_array($field, ['target_demographics', 'budget_allocations', 'program_activities', 'budget_breakdown', 'schedule_summary', 'venue_summary'], true)) {
            return $value;
        }

        if ($field === 'delegate_count') {
            return is_numeric($value) ? (int) $value : null;
        }

        if ($field === 'budget_cost') {
            return is_numeric($value) ? (float) $value : null;
        }

        if (in_array($field, ['specific_objectives', 'major_activities'], true)) {
            if (is_array($value)) {
                return array_values(array_filter($value, fn ($v) => ! blank($v)));
            }
            if (is_string($value)) {
                $lines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value)));

                return array_values($lines);
            }

            return $value;
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        return $value;
    }
}
