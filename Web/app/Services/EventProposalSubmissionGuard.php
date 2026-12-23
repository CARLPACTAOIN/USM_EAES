<?php

namespace App\Services;

use App\Exceptions\ParticipantPpaReadinessException;
use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\ProposalWorkflowTask;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use DomainException;
use Illuminate\Support\Facades\Storage;

class EventProposalSubmissionGuard
{
    public function __construct(private readonly EventSessionScheduleService $schedules) {}

    /** @return array{state: 'ok'|'pending'|'missing', label: string} */
    public function venueStatus(Event $event): array
    {
        $packet = $event->canonicalPpaPacket;
        $locationType = $packet?->location_type ?? $event->location_type;

        if ($locationType === 'online') {
            return ['state' => 'ok', 'label' => 'Venue'];
        }

        if ($locationType === 'off-campus') {
            $hasEvidence = $packet
                ? $this->hasStoredAttachment($packet, CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION, $packet->venue_confirmation_document_path)
                : filled($event->venue_confirmation_document_path) && Storage::exists($event->venue_confirmation_document_path);

            return ['state' => $hasEvidence ? 'ok' : 'missing', 'label' => 'Venue'];
        }

        if (! ($packet ? $packet->venue_id : $event->venue_id)) {
            return ['state' => 'missing', 'label' => 'Venue'];
        }

        $custodian = $event->workflowRun?->tasks->firstWhere('assigned_role', 'venue_custodian');

        if ($custodian && in_array($custodian->status, ProposalWorkflowTask::ACTIVE_STATUSES, true)) {
            return ['state' => 'pending', 'label' => 'Custodian review'];
        }

        return [
            'state' => ! $custodian || in_array($custodian->status, [ProposalWorkflowTask::STATUS_APPROVED, ProposalWorkflowTask::STATUS_NOT_REQUIRED], true) ? 'ok' : 'missing',
            'label' => 'Venue',
        ];
    }

    /** @return list<string> */
    public function missingRequirements(Event $event): array
    {
        if (! $event->requiresVenueConfirmation()) {
            return [];
        }

        $evaluation = $this->evaluate($event);

        return array_values(array_unique(array_column($evaluation['issues'], 'label')));
    }

    /**
     * @return array{
     *     score: int,
     *     total_checks: int,
     *     passed_checks: int,
     *     missing_count: int,
     *     is_submittable: bool,
     *     issues: list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>,
     *     grouped_issues: array<string, list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>>
     * }
     */
    public function readiness(Event $event): array
    {
        if (! $event->requiresVenueConfirmation()) {
            return $this->formatEvaluation(0, 0, []);
        }

        return $this->evaluate($event);
    }

    /**
     * @return array{
     *     score: int,
     *     total_checks: int,
     *     passed_checks: int,
     *     missing_count: int,
     *     is_submittable: bool,
     *     issues: list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>,
     *     grouped_issues: array<string, list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>>
     * }
     */
    public function evaluate(Event $event): array
    {
        $event->loadMissing(['canonicalPpaPacket.attachments', 'venue']);

        $issues = [];
        $totalChecks = 0;
        $passedChecks = 0;
        $packet = $event->canonicalPpaPacket;
        $isEditable = in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true);

        $totalChecks++;
        if (! $packet) {
            $issues[] = [
                'section' => 'basics',
                'section_index' => 1,
                'section_title' => 'Basics',
                'field' => 'canonical_packet',
                'target_id' => 'draft-title',
                'label' => 'proposal (PPA)',
                'message' => 'Proposal (PPA) is required.',
            ];

            return $this->formatEvaluation($totalChecks, $passedChecks, $issues);
        }
        $passedChecks++;

        $totalChecks++;
        if (! in_array($packet->activity_role, [CanonicalPpaPacket::ROLE_ORGANIZER, CanonicalPpaPacket::ROLE_CO_ORGANIZER], true)) {
            $issues[] = [
                'section' => 'basics',
                'section_index' => 1,
                'section_title' => 'Basics',
                'field' => 'activity_role',
                'target_id' => 'draft-title',
                'label' => 'valid organizer activity role',
                'message' => 'Activity role must be organizer or co-organizer.',
            ];
        } else {
            $passedChecks++;
        }

        $totalChecks++;
        if ($packet->event_participation_scope_id !== null) {
            $issues[] = [
                'section' => 'basics',
                'section_index' => 1,
                'section_title' => 'Basics',
                'field' => 'event_participation_scope_id',
                'target_id' => 'draft-title',
                'label' => 'unscoped organizer packet',
                'message' => 'An organizer proposal cannot be linked to a participating organization.',
            ];
        } else {
            $passedChecks++;
        }

        $basicsFields = [
            'proposal_category' => ['target_id' => 'draft-category', 'label' => 'PPA category', 'message' => 'Select a proposal category.'],
            'title' => ['target_id' => 'draft-title', 'label' => 'PPA title', 'message' => 'Event title is required.'],
            'proponent_name' => ['target_id' => 'draft-title', 'label' => 'proponent name', 'message' => 'Proponent name is required.'],
            'proponent_position' => ['target_id' => 'draft-proponent-position', 'label' => 'proponent position', 'message' => 'Proponent position is required.'],
            'proponent_organization' => ['target_id' => 'draft-title', 'label' => 'proponent organization', 'message' => 'Proponent organization is required.'],
            'proponent_email' => ['target_id' => 'draft-title', 'label' => 'proponent email address', 'message' => 'Proponent email is required.'],
            'proponent_contact_number' => ['target_id' => 'draft-proponent-contact', 'label' => 'proponent contact number', 'message' => 'Proponent contact number is required.'],
            'implementing_office' => ['target_id' => 'draft-implementing-office', 'label' => 'implementing office', 'message' => 'Implementing office is required.'],
        ];

        foreach ($basicsFields as $field => $meta) {
            $totalChecks++;
            if (blank(data_get($packet, $field))) {
                $issues[] = [
                    'section' => 'basics',
                    'section_index' => 1,
                    'section_title' => 'Basics',
                    'field' => $field,
                    'target_id' => $meta['target_id'],
                    'label' => $meta['label'],
                    'message' => $meta['message'],
                ];
            } else {
                $passedChecks++;
            }
        }

        $totalChecks++;
        if (blank($packet->start_date) || blank($packet->end_date)) {
            $issues[] = [
                'section' => 'schedule_and_venue',
                'section_index' => 2,
                'section_title' => 'Schedule and venue',
                'field' => 'dates',
                'target_id' => blank($packet->start_date) ? 'draft-start-date' : 'draft-end-date',
                'label' => 'duration or date',
                'message' => 'Start date and end date are required.',
            ];
        } else {
            $passedChecks++;
        }

        if ($isEditable) {
            $start = $event->start_date;
            $end = $event->end_date;
            $dateOrderIssue = $start && $end && $end->lt($start);
            $scheduleMessage = null;

            if (! $dateOrderIssue) {
                try {
                    $this->schedules->validatedProposalDays($event);
                } catch (DomainException $exception) {
                    $scheduleMessage = $exception->getMessage();
                }
            }

            $scheduleChecks = [
                'end_date' => ['draft-end-date', 'end date order', $dateOrderIssue ? 'End date must be on or after the start date.' : null],
                'start_date' => ['draft-start-date', 'future start date', $start && $start->lte(today(config('app.timezone'))) ? 'Start date must be after today.' : null],
                'event_days' => ['draft-event-schedule', 'event schedule', $scheduleMessage],
            ];

            foreach ($scheduleChecks as $field => [$targetId, $label, $message]) {
                $totalChecks++;
                if ($message === null) {
                    $passedChecks++;

                    continue;
                }

                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => $field,
                    'target_id' => $targetId,
                    'label' => $label,
                    'message' => $message,
                ];
            }
        }

        $totalChecks++;
        if (blank($packet->location_type) || ! in_array($packet->location_type, ['on-campus', 'off-campus', 'online'], true)) {
            $issues[] = [
                'section' => 'schedule_and_venue',
                'section_index' => 2,
                'section_title' => 'Schedule and venue',
                'field' => 'location_type',
                'target_id' => 'draft-location-type',
                'label' => 'venue classification',
                'message' => 'Select a venue classification (On-campus, Off-campus, or Online).',
            ];
        } else {
            $passedChecks++;
        }

        if ($packet->location_type === 'on-campus') {
            $totalChecks++;
            if (! $packet->venue_id) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_id',
                    'target_id' => 'draft-venue-id',
                    'label' => filled($event->pending_venue_amendment_reason) ? 'the new venue' : 'active on-campus venue',
                    'message' => filled($event->pending_venue_amendment_reason)
                        ? 'Choose the new venue before resubmitting.'
                        : 'Select an active on-campus venue from the catalog.',
                ];
            } elseif (! $packet->venue()->selectable()->exists()) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_id',
                    'target_id' => 'draft-venue-id',
                    'label' => 'active on-campus venue',
                    'message' => 'Selected on-campus venue is not currently active.',
                ];
            } else {
                $passedChecks++;
            }
        } elseif ($packet->location_type === 'off-campus') {
            $totalChecks++;
            if ($packet->venue_id || blank($packet->location_details)) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'location_details',
                    'target_id' => 'draft-location-details',
                    'label' => 'off-campus venue name and address',
                    'message' => 'Provide the off-campus venue name and complete address.',
                ];
            } else {
                $passedChecks++;
            }

            $totalChecks++;
            if (blank($packet->venue_confirmation_office)) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_confirmation_office',
                    'target_id' => 'draft-confirmation-office',
                    'label' => 'confirming office',
                    'message' => 'Record the external confirming office.',
                ];
            } else {
                $passedChecks++;
            }

            $totalChecks++;
            if (! $packet->venue_confirmation_date) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_confirmation_date',
                    'target_id' => 'draft-confirmation-date',
                    'label' => 'confirmation date',
                    'message' => 'Record the venue confirmation date.',
                ];
            } elseif ($packet->venue_confirmation_date->isFuture()) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_confirmation_date',
                    'target_id' => 'draft-confirmation-date',
                    'label' => 'valid confirmation date',
                    'message' => 'Confirmation date cannot be in the future.',
                ];
            } else {
                $passedChecks++;
            }

            $totalChecks++;
            if (! $this->hasStoredAttachment($packet, CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION, $packet->venue_confirmation_document_path)) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_confirmation_document',
                    'target_id' => 'draft-venue-evidence',
                    'label' => 'venue confirmation evidence',
                    'message' => 'Upload the private venue confirmation evidence file.',
                ];
            } else {
                $passedChecks++;
            }
        } elseif ($packet->location_type === 'online') {
            $totalChecks++;
            if ($packet->venue_id) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'venue_id',
                    'target_id' => 'draft-location-details',
                    'label' => 'online location without campus venue',
                    'message' => 'Online proposals must not reference a campus venue.',
                ];
            } elseif (blank($packet->location_details)) {
                $issues[] = [
                    'section' => 'schedule_and_venue',
                    'section_index' => 2,
                    'section_title' => 'Schedule and venue',
                    'field' => 'location_details',
                    'target_id' => 'draft-location-details',
                    'label' => 'online platform or link',
                    'message' => 'Provide online platform details or link.',
                ];
            } else {
                $passedChecks++;
            }
        }

        $programFields = [
            'rationale' => ['target_id' => 'draft-rationale', 'label' => 'rationale', 'message' => 'Rationale / Significance is required.'],
            'general_objective' => ['target_id' => 'draft-general-objective', 'label' => 'general objective', 'message' => 'General objective is required.'],
            'methodology' => ['target_id' => 'draft-methodology', 'label' => 'methodology', 'message' => 'Methodology / Mechanics is required.'],
            'expected_output' => ['target_id' => 'draft-expected-output', 'label' => 'expected output', 'message' => 'Expected output is required.'],
            'beneficiaries' => ['target_id' => 'draft-beneficiaries', 'label' => 'target beneficiaries or participants', 'message' => 'Target beneficiaries description is required.'],
        ];

        foreach ($programFields as $field => $meta) {
            $totalChecks++;
            if (blank(data_get($packet, $field))) {
                $issues[] = [
                    'section' => 'program_and_beneficiaries',
                    'section_index' => 3,
                    'section_title' => 'Program and beneficiaries',
                    'field' => $field,
                    'target_id' => $meta['target_id'],
                    'label' => $meta['label'],
                    'message' => $meta['message'],
                ];
            } else {
                $passedChecks++;
            }
        }

        $totalChecks++;
        if (! $this->hasNonBlankList($packet->specific_objectives)) {
            $issues[] = [
                'section' => 'program_and_beneficiaries',
                'section_index' => 3,
                'section_title' => 'Program and beneficiaries',
                'field' => 'specific_objectives',
                'target_id' => 'draft-specific-objectives',
                'label' => 'specific objectives',
                'message' => 'At least one specific objective is required.',
            ];
        } else {
            $passedChecks++;
        }

        $proposalCategory = $packet->proposal_category ?: $event->proposal_category;
        $totalChecks++;
        if ($proposalCategory === 'activity') {
            if (! $this->hasCompleteProgramActivities($event, $packet->program_activities)) {
                $issues[] = [
                    'section' => 'program_and_beneficiaries',
                    'section_index' => 3,
                    'section_title' => 'Program and beneficiaries',
                    'field' => 'program_activities',
                    'target_id' => 'draft-activities',
                    'label' => 'program of activities',
                    'message' => 'Add at least one item per session. Fill in each item’s activity, person-in-charge, and times within its session.',
                ];
            } else {
                $passedChecks++;
            }
        } else {
            if (! $this->hasNonBlankList($packet->major_activities)) {
                $issues[] = [
                    'section' => 'program_and_beneficiaries',
                    'section_index' => 3,
                    'section_title' => 'Program and beneficiaries',
                    'field' => 'major_activities',
                    'target_id' => 'draft-activities',
                    'label' => 'major activities',
                    'message' => 'At least one major activity is required.',
                ];
            } else {
                $passedChecks++;
            }
        }

        $totalChecks++;
        if (blank($packet->source_of_fund)) {
            $issues[] = [
                'section' => 'budget',
                'section_index' => 4,
                'section_title' => 'Budget',
                'field' => 'source_of_fund',
                'target_id' => 'draft-source-of-fund',
                'label' => 'source of fund',
                'message' => 'Source of fund is required.',
            ];
        } else {
            $passedChecks++;
        }

        $totalChecks++;
        if ($packet->budget_cost === null || (float) $packet->budget_cost < 0) {
            $issues[] = [
                'section' => 'budget',
                'section_index' => 4,
                'section_title' => 'Budget',
                'field' => 'budget_cost',
                'target_id' => 'draft-budget-cost',
                'label' => 'budget cost',
                'message' => 'Total budget cost is required.',
            ];
        } else {
            $passedChecks++;
        }

        $totalChecks++;
        $budgetIssue = match (true) {
            ! $this->hasCompleteBudgetBreakdown($packet->budget_breakdown) => 'Itemized budget breakdown with items and amounts is required.',
            $isEditable && $packet->budget_cost !== null
                && $this->budgetItemCents($packet->budget_breakdown) !== (int) round((float) $packet->budget_cost * 100) => 'Budget item amounts must add up to the total budget cost.',
            default => null,
        };
        if ($budgetIssue !== null) {
            $issues[] = [
                'section' => 'budget',
                'section_index' => 4,
                'section_title' => 'Budget',
                'field' => 'budget_breakdown',
                'target_id' => 'draft-budget-breakdown',
                'label' => 'budget breakdown',
                'message' => $budgetIssue,
            ];
        } else {
            $passedChecks++;
        }

        $totalChecks++;
        $draftedQuestions = EventEvaluationForm::draftedQuestions($event) ?? [];
        $questionIssue = match (true) {
            $draftedQuestions !== [] && ! EvaluationQuestions::hasLikert($draftedQuestions) => 'Add at least one Likert scale question.',
            collect($draftedQuestions)->contains(fn (array $question): bool => trim($question['label']) === '') => 'Every evaluation question needs text. Fill in or remove blank questions.',
            default => null,
        };
        if ($questionIssue !== null) {
            $issues[] = [
                'section' => 'evaluation_and_supporting_files',
                'section_index' => 5,
                'section_title' => 'Evaluation & files',
                'field' => 'evaluation_questions',
                'target_id' => 'draft-evaluation-questions',
                'label' => 'evaluation questions',
                'message' => $questionIssue,
            ];
        } else {
            $passedChecks++;
        }

        return $this->formatEvaluation($totalChecks, $passedChecks, $issues);
    }

    /**
     * @param  list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>  $issues
     * @return array{
     *     score: int,
     *     total_checks: int,
     *     passed_checks: int,
     *     missing_count: int,
     *     is_submittable: bool,
     *     issues: list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>,
     *     grouped_issues: array<string, list<array{section: string, section_index: int, section_title: string, field: string, target_id: string, label: string, message: string}>>
     * }
     */
    private function formatEvaluation(int $totalChecks, int $passedChecks, array $issues): array
    {
        $groupedIssues = [
            'basics' => [],
            'schedule_and_venue' => [],
            'program_and_beneficiaries' => [],
            'budget' => [],
            'evaluation_and_supporting_files' => [],
            'review_and_submit' => [],
        ];

        foreach ($issues as $issue) {
            $sec = $issue['section'] ?? 'basics';
            if (isset($groupedIssues[$sec])) {
                $groupedIssues[$sec][] = $issue;
            }
        }

        $score = $totalChecks > 0 ? (int) round(($passedChecks / $totalChecks) * 100) : 100;

        return [
            'score' => $score,
            'total_checks' => $totalChecks,
            'passed_checks' => $passedChecks,
            'missing_count' => count($issues),
            'is_submittable' => count($issues) === 0,
            'submittable' => count($issues) === 0,
            'issues' => $issues,
            'grouped_issues' => $groupedIssues,
        ];
    }

    public function assertSubmittable(Event $event): void
    {
        $missing = $this->missingRequirements($event);

        if ($missing !== []) {
            throw new DomainException('Complete the following before submission: '.implode(', ', $missing).'.');
        }
    }

    /** @return list<string> */
    public function missingParticipantRequirements(CanonicalPpaPacket $packet): array
    {
        return array_column($this->participantReadiness($packet)['issues'], 'label');
    }

    public function participantReadiness(CanonicalPpaPacket $packet): array
    {
        $scope = $packet->participationScope;
        $budgetItems = is_array($packet->budget_breakdown) ? $packet->budget_breakdown : [];
        $completeBudget = $this->hasCompleteBudgetBreakdown($budgetItems)
            && collect($budgetItems)->every(fn (mixed $row): bool => is_array($row)
                && filled($row['item'] ?? null)
                && is_numeric($row['amount'] ?? null)
                && (float) $row['amount'] >= 0);
        $budgetIssue = match (true) {
            ((float) $packet->budget_cost > 0 || $budgetItems !== []) && ! $completeBudget => 'Enter a description and amount for each budget item.',
            $packet->budget_cost !== null
                && $this->budgetItemCents($budgetItems) !== (int) round((float) $packet->budget_cost * 100) => 'Budget item amounts must add up to the budget contribution.',
            default => null,
        };

        $checks = [
            'activity_role' => ['participant activity role', $packet->activity_role === CanonicalPpaPacket::ROLE_PARTICIPANT, 'basics'],
            'participation_scope' => ['participating organization', filled($packet->event_participation_scope_id), 'basics'],
            'invited_scope' => ['invited participating organization', ! $scope || $scope->isParticipant(), 'basics'],
            'proponent_name' => ['proponent name', filled($packet->proponent_name), 'basics'],
            'proponent_position' => ['proponent position', filled($packet->proponent_position), 'basics'],
            'proponent_organization' => ['proponent organization', filled($packet->proponent_organization), 'basics'],
            'proponent_email' => ['proponent email address', filled($packet->proponent_email), 'basics'],
            'delegate_count' => ['delegate count', $packet->delegate_count > 0, 'basics', 'Enter at least one delegate.'],
            'source_of_fund' => ['source of fund', filled($packet->source_of_fund), 'budget'],
            'budget_cost' => ['budget contribution', $packet->budget_cost !== null && (float) $packet->budget_cost >= 0, 'budget'],
            'budget_breakdown' => ['budget breakdown', $budgetIssue === null, 'budget', $budgetIssue],
        ];

        $issues = [];
        foreach ($checks as $field => [$label, $passed, $section]) {
            if (! $passed) {
                $issues[] = [
                    'field' => $field,
                    'label' => $label,
                    'message' => $checks[$field][3] ?? ucfirst($label).' is required.',
                    'section' => $section,
                    'section_title' => $section === 'budget' ? 'Budget' : 'Participant details',
                    'target_id' => 'participant-'.str_replace('_', '-', $field),
                ];
            }
        }

        return $this->formatEvaluation(count($checks), count($checks) - count($issues), $issues);
    }

    public function assertParticipantSubmittable(CanonicalPpaPacket $packet): void
    {
        $issues = $this->participantReadiness($packet)['issues'];

        if ($issues !== []) {
            throw new ParticipantPpaReadinessException(
                array_column($issues, 'message', 'field'),
                array_column($issues, 'label'),
            );
        }
    }

    /** @return array<string, string> */
    private function requiredPacketFields(): array
    {
        return [
            'activity_role' => 'activity role',
            'proposal_category' => 'PPA category',
            'title' => 'PPA title',
            'proponent_name' => 'proponent name',
            'proponent_position' => 'proponent position',
            'proponent_organization' => 'proponent organization',
            'proponent_email' => 'proponent email address',
            'proponent_contact_number' => 'proponent contact number',
            'implementing_office' => 'implementing office',
            'source_of_fund' => 'source of fund',
            'budget_cost' => 'budget cost',
            'start_date' => 'duration or date',
            'end_date' => 'duration or date',
            'location_type' => 'venue classification',
            'rationale' => 'rationale',
            'general_objective' => 'general objective',
            'methodology' => 'methodology',
            'expected_output' => 'expected output',
            'beneficiaries' => 'target beneficiaries or participants',
        ];
    }

    /** @return list<string> */
    private function missingStructuredPacketRequirements(Event $event, CanonicalPpaPacket $packet, ?string $proposalCategory): array
    {
        $missing = [];

        if (! $this->hasNonBlankList($packet->specific_objectives)) {
            $missing[] = 'specific objectives';
        }

        if ($proposalCategory === 'activity') {
            if (! $this->hasCompleteProgramActivities($event, $packet->program_activities)) {
                $missing[] = 'program of activities';
            }
        } elseif (! $this->hasNonBlankList($packet->major_activities)) {
            $missing[] = 'major activities';
        }

        if (! $this->hasCompleteBudgetBreakdown($packet->budget_breakdown)) {
            $missing[] = 'budget breakdown';
        }

        return $missing;
    }

    private function hasNonBlankList(mixed $items): bool
    {
        if (! is_array($items) || $items === []) {
            return false;
        }

        foreach ($items as $item) {
            if (! blank($item)) {
                return true;
            }
        }

        return false;
    }

    private function hasCompleteProgramActivities(Event $event, ?array $activities): bool
    {
        $sessions = [];
        foreach ($this->schedules->proposalDays($event) as $day) {
            $date = $day['date'] ?? null;
            if (! is_string($date) || blank($date) || empty($day['sessions'])) {
                return false;
            }

            foreach ($day['sessions'] as $session) {
                $start = $session['start_time'] ?? null;
                $end = $session['end_time'] ?? null;
                if (! $this->isProgramTime($start) || ! $this->isProgramTime($end) || $start >= $end) {
                    return false;
                }
                $sessions["$date|$start|$end"] = true;
            }
        }

        if ($sessions === []) {
            return false;
        }

        $remaining = $sessions;
        foreach ($activities ?? [] as $item) {
            $date = $item['date'] ?? null;
            $start = $item['start_time'] ?? null;
            $end = $item['end_time'] ?? null;
            if (
                ! is_array($item)
                || ! is_string($date)
                || ! $this->isProgramTime($start) || ! $this->isProgramTime($end) || $start >= $end
                || ! is_string($item['activity'] ?? null) || blank($item['activity'])
                || ! is_string($item['person_in_charge'] ?? null) || blank($item['person_in_charge'])
            ) {
                return false;
            }

            // Rows saved before item times were added used the session window as their own times.
            $usesSessionWindow = array_key_exists('session_start', $item) || array_key_exists('session_end', $item);
            $sessionStart = $usesSessionWindow ? ($item['session_start'] ?? null) : $start;
            $sessionEnd = $usesSessionWindow ? ($item['session_end'] ?? null) : $end;
            if (! $this->isProgramTime($sessionStart) || ! $this->isProgramTime($sessionEnd)) {
                return false;
            }

            $key = "$date|$sessionStart|$sessionEnd";
            if (! isset($sessions[$key]) || $start < $sessionStart || $end > $sessionEnd) {
                return false;
            }
            unset($remaining[$key]);
        }

        return $remaining === [];
    }

    private function isProgramTime(mixed $time): bool
    {
        return is_string($time) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $time) === 1;
    }

    private function hasCompleteBudgetBreakdown(mixed $items): bool
    {
        if (! is_array($items) || $items === []) {
            return false;
        }

        foreach ($items as $item) {
            if (
                is_array($item)
                && ! blank($item['item'] ?? null)
                && array_key_exists('amount', $item)
                && is_numeric($item['amount'])
            ) {
                return true;
            }
        }

        return false;
    }

    private function budgetItemCents(array $items): int
    {
        return collect($items)->sum(function (mixed $item): int {
            $amount = data_get($item, 'amount');

            return is_numeric($amount) ? (int) round((float) $amount * 100) : 0;
        });
    }

    private function hasStoredAttachment(
        CanonicalPpaPacket $packet,
        string $type,
        ?string $legacyPath,
    ): bool {
        $attachment = $packet->attachments->firstWhere('attachment_type', $type);
        if (blank($legacyPath)) {
            return false;
        }

        $attachmentPath = $attachment?->getRawOriginal('path');
        if ($attachmentPath !== null && $attachmentPath !== $legacyPath) {
            return false;
        }

        $path = $attachmentPath ?: $legacyPath;

        return filled($path) && Storage::exists($path);
    }
}
