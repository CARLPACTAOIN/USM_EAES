<?php

namespace App\Support;

use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventPermitVersion;
use App\Models\ParticipantPermitVersion;
use App\Models\ProposalRevisionChange;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class VenueConfirmationEvidence
{
    public const EMPTY_ATTRIBUTES = [
        'venue_confirmation_office' => null,
        'venue_confirmation_date' => null,
        'venue_confirmation_reference_number' => null,
        'venue_confirmation_document_path' => null,
        'venue_confirmation_document_original_name' => null,
    ];

    public static function withoutConfirmation(?array $summary): ?array
    {
        return $summary === null ? null : Arr::except($summary, [
            'confirmation_office', 'confirmation_date', 'confirmation_reference_number',
            'confirmation_document_path', 'confirmation_document_original_name',
            ...array_keys(self::EMPTY_ATTRIBUTES),
        ]);
    }

    /** Schedule cleanup before replacing or clearing an event's current confirmation evidence. */
    public static function discardAfterCommit(Event $event, ?CanonicalPpaPacket $packet): void
    {
        self::discardUnreferencedAfterCommit(self::paths($event, $packet));
    }

    /** @return Collection<int, string|null> */
    public static function paths(Event $event, ?CanonicalPpaPacket $packet): Collection
    {
        return collect([
            $event->venue_confirmation_document_path,
            $packet?->venue_confirmation_document_path,
            ...($packet?->attachments()->where('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)->pluck('path')->all() ?? []),
        ]);
    }

    /** @param Collection<int, string|null> $paths */
    public static function discardUnreferencedAfterCommit(Collection $paths): void
    {
        $paths = $paths->filter()->unique();

        if ($paths->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($paths): void {
            foreach ($paths as $path) {
                try {
                    if (! self::isReferenced($path)) {
                        Storage::delete($path);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });
    }

    private static function isReferenced(string $path): bool
    {
        if (Event::where('venue_confirmation_document_path', $path)->orWhere('proposal_document_path', $path)->exists()
            || CanonicalPpaPacket::where('venue_confirmation_document_path', $path)->orWhere('supporting_document_path', $path)->exists()
            || CanonicalPpaAttachment::where('path', $path)->exists()
            || EventParticipationScope::where('ppa_softcopy_path', $path)->exists()
            || EventPermitVersion::where('confirmation_document_path', $path)->orWhere('ppa_document_path', $path)->exists()) {
            return true;
        }

        // Older records may retain the file only inside a snapshot or its attachment list.
        return self::snapshotReferences(EventPermitVersion::query(), $path, [
            'canonical_packet_snapshot', 'evidence_snapshot', 'proposal_snapshot', 'permit_snapshot', 'approval_metadata_snapshot',
        ])
            || self::snapshotReferences(ParticipantPermitVersion::query(), $path, ['participant_snapshot'])
            || self::snapshotReferences(ProposalRevisionCycle::query(), $path, ['baseline'])
            || self::snapshotReferences(ProposalRevisionItem::query(), $path, ['baseline'])
            || self::snapshotReferences(ProposalRevisionChange::query(), $path, ['before_value', 'after_value']);
    }

    private static function snapshotReferences(Builder $records, string $path, array $columns): bool
    {
        $records->select('id', ...$columns)->where(function (Builder $query) use ($columns, $path): void {
            foreach ($columns as $column) {
                $query->orWhereRaw("CAST({$column} AS TEXT) LIKE ?", ['%'.basename($path).'%']);
            }
        });

        return $records->lazyById()->contains(function ($record) use ($columns, $path): bool {
            foreach ($columns as $column) {
                if (in_array($path, Arr::flatten($record->{$column} ?? []), true)) {
                    return true;
                }
            }

            return false;
        });
    }
}
