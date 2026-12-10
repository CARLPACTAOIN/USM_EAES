<?php

namespace App\Support;

use App\Models\CanonicalPpaAttachment;
use App\Models\ProposalRevisionChange;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Turns recorded revision changes into reviewer-readable rows (walkthrough F-059).
 * Recorded data stays as-is; this only formats it.
 */
class ProposalRevisionChangePresenter
{
    private const LABELS = [
        'activity_role' => 'Activity role',
        'proposal_category' => 'Category',
        'title' => 'Title',
        'proponent_name' => 'Proponent',
        'proponent_position' => 'Proponent position',
        'proponent_organization' => 'Proponent organization',
        'proponent_email' => 'Proponent email',
        'proponent_contact_number' => 'Proponent contact number',
        'implementing_office' => 'Implementing office',
        'collaborating_office' => 'Collaborating office',
        'source_of_fund' => 'Source of funds',
        'budget_cost' => 'Total budget',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'location_type' => 'Venue type',
        'venue_id' => 'Venue',
        'location_details' => 'Venue details',
        'venue_confirmation_office' => 'Venue confirmation office',
        'venue_confirmation_date' => 'Venue confirmation date',
        'venue_confirmation_reference_number' => 'Venue confirmation reference',
        'venue_confirmation_document_original_name' => 'Venue confirmation file',
        'rationale' => 'Rationale',
        'general_objective' => 'General objective',
        'specific_objectives' => 'Specific objectives',
        'methodology' => 'Methodology',
        'major_activities' => 'Major activities',
        'program_activities' => 'Program of activities',
        'expected_output' => 'Expected output',
        'beneficiaries' => 'Beneficiaries',
        'budget_breakdown' => 'Budget breakdown',
        'delegate_count' => 'Delegate count',
        'supporting_document_original_name' => 'Supporting file',
    ];

    /** Derived, internal, or duplicated by another row. */
    private const HIDDEN = [
        'event_id', 'event_participation_scope_id', 'prepared_by_user_id',
        'schedule_summary', 'venue_summary',
        'venue_confirmation_document_path', 'supporting_document_path',
    ];

    private const ATTACHMENT_TYPES = [
        CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION => 'Venue confirmation file',
    ];

    /**
     * @param  iterable<ProposalRevisionChange>  $changes
     * @return list<array{label: string, before: string, after: string}>
     */
    public function present(iterable $changes): array
    {
        $changes = collect($changes);
        $fields = $changes->where('change_type', 'packet_field')->pluck('field_key');
        $hideLocationDetails = $fields->contains('venue_id');

        return $changes
            ->reject(fn (ProposalRevisionChange $change): bool => $change->change_type === 'packet_field'
                && (in_array($change->field_key, self::HIDDEN, true) || ($hideLocationDetails && $change->field_key === 'location_details')))
            ->map(fn (ProposalRevisionChange $change): array => $change->change_type === 'attachment'
                ? $this->attachmentRow($change)
                : $this->fieldRow($change))
            ->values()
            ->all();
    }

    /** @return array{label: string, before: string, after: string} */
    private function fieldRow(ProposalRevisionChange $change): array
    {
        $field = (string) $change->field_key;

        return [
            'label' => self::LABELS[$field] ?? Str::of($field)->replace('_', ' ')->ucfirst()->toString(),
            'before' => $this->formatValue($field, data_get($change->before_value, 'value')),
            'after' => $this->formatValue($field, data_get($change->after_value, 'value')),
        ];
    }

    /** @return array{label: string, before: string, after: string} */
    private function attachmentRow(ProposalRevisionChange $change): array
    {
        $type = data_get($change->after_value, 'attachment_type') ?? data_get($change->before_value, 'attachment_type');

        return [
            'label' => self::ATTACHMENT_TYPES[$type] ?? ($type ? Str::of($type)->replace('_', ' ')->ucfirst()->append(' file')->toString() : 'Attachment'),
            'before' => $this->none(data_get($change->before_value, 'original_name')),
            'after' => $this->none(data_get($change->after_value, 'original_name')),
        ];
    }

    private function formatValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return 'None';
        }

        if ($field === 'venue_id') {
            return Venue::query()->find($value)?->displayName() ?? 'Venue no longer listed';
        }

        if (str_ends_with($field, '_user_id')) {
            return User::query()->find($value)?->name ?? 'Unknown account';
        }

        if (in_array($field, ['start_date', 'end_date', 'venue_confirmation_date'], true)) {
            try {
                return Carbon::parse($value)->format('M d, Y');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if ($field === 'budget_cost' && is_numeric($value)) {
            return 'PHP '.number_format((float) $value, 2);
        }

        if ($field === 'location_type') {
            return Str::of((string) $value)->replace('-', ' ')->ucfirst()->toString();
        }

        if (is_array($value)) {
            return $this->formatList($value);
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }

    /** @param array<mixed> $value */
    private function formatList(array $value): string
    {
        $items = collect($value)->map(function (mixed $item): ?string {
            if (is_scalar($item)) {
                return (string) $item;
            }
            if (is_array($item)) {
                $text = $item['item'] ?? $item['activity'] ?? $item['title'] ?? $item['name'] ?? null;
                $amount = $item['amount'] ?? null;

                return $text !== null ? trim($text.($amount !== null && is_numeric($amount) ? ' (PHP '.number_format((float) $amount, 2).')' : '')) : null;
            }

            return null;
        })->filter(fn (?string $text): bool => filled($text));

        $count = count($value);
        $label = $count.' '.Str::plural('item', $count);

        return $items->isEmpty() ? $label : $label.': '.Str::limit($items->implode('; '), 240);
    }

    private function none(mixed $value): string
    {
        return filled($value) ? (string) $value : 'None';
    }
}
