<?php

namespace App\Support;

use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\ProposalWorkflowTask;
use DateTimeInterface;
use Illuminate\Support\Carbon;

class ProposalRevisionTargets
{
    public const TYPE_PACKET_SECTION = 'packet_section';

    public const TYPE_ATTACHMENT_REQUIREMENT = 'attachment_requirement';

    /** @return array{int, string} */
    public static function editorSection(?string $key): array
    {
        return match ($key) {
            'proponent' => [1, 'basics-heading'],
            'schedule' => [2, 'schedule-heading'],
            'venue', 'venue_confirmation' => [2, 'venue-heading'],
            'objectives' => [3, 'program-purpose-heading'],
            'activities' => [3, 'program-approach-heading'],
            'beneficiaries' => [3, 'program-reach-heading'],
            'budget' => [4, 'budget-heading'],
            default => [5, 'files-heading'],
        };
    }

    public static function editorUrl(Event $event, string $key): string
    {
        [$section, $heading] = self::editorSection($key);

        return route('dashboard.proposal-drafts.edit', ['event' => $event, 'section' => $section]).'#'.$heading;
    }

    /**
     * @return array<string, array<int, array{type: string, key: string, label: string, description: string, anchor: string}>>
     */
    public function optionsForTask(ProposalWorkflowTask $task): array
    {
        $packet = $this->packetForTask($task);

        if ($packet?->isParticipant()) {
            return [
                'Packet sections' => [
                    $this->option(self::TYPE_PACKET_SECTION, 'proponent', 'Proponent details', 'Name, position, email, and contact number.'),
                    $this->option(self::TYPE_PACKET_SECTION, 'objectives', 'Participation remarks and objectives', 'Remarks and specific objectives for this participant.'),
                    $this->option(self::TYPE_PACKET_SECTION, 'budget', 'Budget and funding', 'Source of fund, budget contribution, and itemized expenses.'),
                    $this->option(self::TYPE_PACKET_SECTION, 'beneficiaries', 'Delegate count', 'Number of delegates from the participant organization.'),
                ],
                'Attachment requirements' => [
                    $this->option(self::TYPE_ATTACHMENT_REQUIREMENT, CanonicalPpaAttachment::TYPE_SUPPORTING, 'Supporting file', 'Supporting document for this participant.'),
                ],
            ];
        }

        return [
            'Packet sections' => $this->packetSectionOptions(),
            'Attachment requirements' => $this->attachmentRequirementOptions($packet),
        ];
    }

    /**
     * @return array{type: string, key: string, label: string, description: string, anchor: string}|null
     */
    public function normalizeForTask(ProposalWorkflowTask $task, ?string $type, ?string $key): ?array
    {
        if (blank($type) || blank($key)) {
            return null;
        }

        foreach ($this->optionsForTask($task) as $options) {
            foreach ($options as $option) {
                if ($option['type'] === $type && $option['key'] === $key) {
                    return $option;
                }
            }
        }

        return null;
    }

    public function targetAddressedAt(ProposalWorkflowTask $task): ?Carbon
    {
        $target = data_get($task->metadata, 'revision.target');

        return is_array($target) ? $this->targetAddressedAtForTarget($task, $target) : null;
    }

    /** @param array{type?: string|null, key?: string|null} $target */
    public function targetAddressedAtForTarget(ProposalWorkflowTask $task, array $target): ?Carbon
    {

        $packet = $this->packetForTask($task);

        if (! $packet) {
            return null;
        }

        if (($target['type'] ?? null) === self::TYPE_ATTACHMENT_REQUIREMENT) {
            $attachmentType = $this->attachmentTypeForKey($target['key'] ?? null);

            return $packet->attachments
                ->firstWhere('attachment_type', $attachmentType)
                ?->updated_at;
        }

        if (($target['type'] ?? null) === self::TYPE_PACKET_SECTION) {
            return $packet->updated_at;
        }

        return null;
    }

    /**
     * @param  array{type?: string|null, key?: string|null}  $target
     */
    public function targetFingerprintForTask(ProposalWorkflowTask $task, array $target): ?string
    {
        if (($target['type'] ?? null) !== self::TYPE_PACKET_SECTION) {
            return null;
        }

        $packet = $this->packetForTask($task);

        if (! $packet) {
            return null;
        }

        $fields = $this->packetSectionFields((string) ($target['key'] ?? ''));

        if ($fields === []) {
            return null;
        }

        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $this->normalizeValue(data_get($packet, $field));
        }

        return sha1((string) json_encode($values));
    }

    public function labelForMetadata(mixed $target): ?string
    {
        if (! is_array($target)) {
            return null;
        }

        return filled($target['label'] ?? null) ? (string) $target['label'] : null;
    }

    /** @return array<string, mixed>|null */
    public function packetSnapshotForTask(ProposalWorkflowTask $task): ?array
    {
        return $this->packetForTask($task)?->toArray();
    }

    /**
     * @param  array<string, mixed>  $baseline
     * @return list<array{change_type: string, field_key: string, before_value: array<string, mixed>|null, after_value: array<string, mixed>|null}>
     */
    public function changesSinceBaseline(ProposalWorkflowTask $task, array $baseline): array
    {
        $current = $this->packetSnapshotForTask($task) ?? [];
        $changes = [];

        foreach (collect(array_keys($baseline))->merge(array_keys($current))->unique() as $field) {
            if (in_array($field, ['id', 'created_at', 'updated_at', 'attachments'], true)) {
                continue;
            }
            $before = $this->normalizeValue($baseline[$field] ?? null);
            $after = $this->normalizeValue($current[$field] ?? null);
            if ($before !== $after) {
                $changes[] = ['change_type' => 'packet_field', 'field_key' => $field, 'before_value' => ['value' => $before], 'after_value' => ['value' => $after]];
            }
        }

        $beforeAttachments = collect($baseline['attachments'] ?? [])->keyBy(fn (array $attachment): string => (string) ($attachment['id'] ?? $attachment['attachment_type']));
        $afterAttachments = collect($current['attachments'] ?? [])->keyBy(fn (array $attachment): string => (string) ($attachment['id'] ?? $attachment['attachment_type']));
        foreach ($beforeAttachments->keys()->merge($afterAttachments->keys())->unique() as $key) {
            $before = $this->normalizeAttachment($beforeAttachments->get($key));
            $after = $this->normalizeAttachment($afterAttachments->get($key));
            if ($before !== $after) {
                $changes[] = ['change_type' => 'attachment', 'field_key' => (string) $key, 'before_value' => $before, 'after_value' => $after];
            }
        }

        return $changes;
    }

    /** @param array{type?: string|null, key?: string|null} $target */
    public function targetChangedSinceBaseline(ProposalWorkflowTask $task, array $target, ?string $fingerprint, array $baseline = []): bool
    {
        if (($target['type'] ?? null) === self::TYPE_PACKET_SECTION) {
            $currentFingerprint = $this->targetFingerprintForTask($task, $target);

            return $fingerprint !== null && $currentFingerprint !== null && $fingerprint !== $currentFingerprint;
        }

        if (($target['type'] ?? null) === self::TYPE_ATTACHMENT_REQUIREMENT) {
            $attachmentType = $this->attachmentTypeForKey($target['key'] ?? null);
            $current = $this->packetSnapshotForTask($task) ?? [];
            $before = collect($baseline['attachments'] ?? [])
                ->firstWhere('attachment_type', $attachmentType);
            $after = collect($current['attachments'] ?? [])
                ->firstWhere('attachment_type', $attachmentType);

            return $this->normalizeAttachment($before) !== $this->normalizeAttachment($after);
        }

        return false;
    }

    private function packetForTask(ProposalWorkflowTask $task): ?CanonicalPpaPacket
    {
        $task->loadMissing([
            'workflowRun.event.canonicalPpaPacket.attachments',
            'workflowRun.participationScope.canonicalPpaPacket.attachments',
        ]);

        return $task->workflowRun->participationScope?->canonicalPpaPacket
            ?: $task->workflowRun->event->canonicalPpaPacket;
    }

    /**
     * @return array<int, array{type: string, key: string, label: string, description: string, anchor: string}>
     */
    private function packetSectionOptions(): array
    {
        return [
            $this->option(self::TYPE_PACKET_SECTION, 'proponent', 'Proponent and governance details', 'Names, positions, offices, contact details, and organizer context.'),
            $this->option(self::TYPE_PACKET_SECTION, 'schedule', 'Schedule and duration', 'Activity dates, time blocks, and schedule summary.'),
            $this->option(self::TYPE_PACKET_SECTION, 'venue', 'Venue or platform details', 'On-campus, off-campus, or online location and venue confirmation data.'),
            $this->option(self::TYPE_PACKET_SECTION, 'objectives', 'Rationale and objectives', 'Rationale, general objective, and specific objectives.'),
            $this->option(self::TYPE_PACKET_SECTION, 'activities', 'Methodology and activities', 'Mechanics, major activities, and program of activities.'),
            $this->option(self::TYPE_PACKET_SECTION, 'budget', 'Budget and funding', 'Source of fund, budget cost, and budget breakdown.'),
            $this->option(self::TYPE_PACKET_SECTION, 'beneficiaries', 'Expected output and beneficiaries', 'Expected output, participant groups, and beneficiary details.'),
        ];
    }

    /**
     * @return array<int, array{type: string, key: string, label: string, description: string, anchor: string}>
     */
    private function attachmentRequirementOptions(?CanonicalPpaPacket $packet): array
    {
        $options = [
            $this->option(self::TYPE_ATTACHMENT_REQUIREMENT, CanonicalPpaAttachment::TYPE_PROPOSAL, 'PPA proposal attachment', 'Uploaded proposal packet softcopy or generated packet evidence.'),
        ];

        if (
            ! $packet
            || $packet->location_type === 'off-campus'
            || filled($packet->venue_confirmation_document_path)
            || $packet->attachments->contains('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)
        ) {
            $options[] = $this->option(self::TYPE_ATTACHMENT_REQUIREMENT, CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION, 'Venue confirmation evidence', 'Private venue confirmation file, office, date, and reference details.');
        }

        if (
            ! $packet
            || filled($packet->supporting_document_path)
            || $packet->attachments->contains('attachment_type', CanonicalPpaAttachment::TYPE_SUPPORTING)
        ) {
            $options[] = $this->option(self::TYPE_ATTACHMENT_REQUIREMENT, CanonicalPpaAttachment::TYPE_SUPPORTING, 'Supporting checklist evidence', 'Participant or checklist support document required by the packet.');
        }

        return $options;
    }

    /**
     * @return array{type: string, key: string, label: string, description: string, anchor: string}
     */
    private function option(string $type, string $key, string $label, string $description): array
    {
        return [
            'type' => $type,
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'anchor' => str($type.'-'.$key)->replace('_', '-')->toString(),
        ];
    }

    private function attachmentTypeForKey(?string $key): ?string
    {
        return match ($key) {
            CanonicalPpaAttachment::TYPE_PROPOSAL => CanonicalPpaAttachment::TYPE_PROPOSAL,
            CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION => CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION,
            CanonicalPpaAttachment::TYPE_SUPPORTING => CanonicalPpaAttachment::TYPE_SUPPORTING,
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function packetSectionFields(string $key): array
    {
        return match ($key) {
            'proponent' => [
                'activity_role',
                'proposal_category',
                'title',
                'proponent_name',
                'proponent_position',
                'proponent_organization',
                'proponent_email',
                'proponent_contact_number',
                'implementing_office',
                'collaborating_office',
            ],
            'schedule' => [
                'start_date',
                'end_date',
                'schedule_summary',
                'program_activities',
            ],
            'venue' => [
                'location_type',
                'venue_id',
                'location_details',
                'venue_confirmation_office',
                'venue_confirmation_date',
                'venue_confirmation_reference_number',
                'venue_confirmation_document_original_name',
            ],
            'objectives' => [
                'rationale',
                'general_objective',
                'specific_objectives',
            ],
            'activities' => [
                'methodology',
                'major_activities',
                'program_activities',
            ],
            'budget' => [
                'source_of_fund',
                'budget_cost',
                'budget_breakdown',
            ],
            'beneficiaries' => [
                'expected_output',
                'beneficiaries',
                'delegate_count',
            ],
            default => [],
        };
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if (is_array($value)) {
            return collect($value)
                ->map(fn (mixed $item): mixed => $this->normalizeValue($item))
                ->all();
        }

        return $value;
    }

    /** @return array<string, mixed>|null */
    private function normalizeAttachment(mixed $attachment): ?array
    {
        if (! is_array($attachment)) {
            return null;
        }

        return collect($attachment)
            ->except(['id', 'canonical_ppa_packet_id', 'created_at', 'updated_at'])
            ->map(fn (mixed $value): mixed => $this->normalizeValue($value))
            ->all();
    }
}
