<?php

namespace App\Services;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AuditLog;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Links scans that arrived before the student's QR or ID was known to Eventia. */
class UnlinkedScanLinker
{
    public function __construct(private readonly ParticipationScopeService $participationScopes) {}

    /** Links every waiting scan of one QR value to the student. Returns false when someone already decided it. */
    public function link(PendingStudentLink $pendingLink, User $student, User $actor, ?string $notes = null, bool $automatic = false): bool
    {
        $linked = DB::transaction(function () use ($pendingLink, $student, $actor, $notes, $automatic): bool {
            $link = PendingStudentLink::lockForUpdate()->findOrFail($pendingLink->id);
            if ($link->status !== 'pending') {
                return false;
            }

            $linkedScans = RawScan::where('event_id', $link->event_id)
                ->when($link->event_participation_scope_id, fn ($query, $scopeId) => $query->where('event_participation_scope_id', $scopeId))
                ->where('qr_code_value', $link->qr_code_value)
                ->whereNull('student_id')
                ->update(['student_id' => $student->id]);

            $link->update([
                'status' => 'resolved',
                'resolved_student_id' => $student->id,
                'resolved_by' => $actor->id,
                'notes' => $notes,
                'resolved_at' => now(),
            ]);

            AuditLog::create([
                'target_id' => $link->id,
                'admin_id' => $actor->id,
                'action' => 'resolve-pending-student-link',
                'details' => [
                    'event_id' => $link->event_id,
                    'qr_code_value' => $link->qr_code_value,
                    'student_id' => $student->id,
                    // Scope, reason, and outcome for PRD 8 audit compliance (walkthrough F-082).
                    'organization_id' => $link->organization_id,
                    'event_participation_scope_id' => $link->event_participation_scope_id,
                    'reason' => $notes,
                    'outcome' => 'linked',
                    'automatic' => $automatic,
                    'linked_raw_scans' => $linkedScans,
                ],
            ]);

            return true;
        });

        if ($linked) {
            ResolveAttendanceJob::dispatch($pendingLink->event_id, [$student->id], $pendingLink->event_participation_scope_id)->afterCommit();
        }

        return $linked;
    }

    /** Links the scans waiting for this student's own QR or ID number. */
    public function matchStudent(User $student): int
    {
        return $this->match(PendingStudentLink::query()
            ->whereIn('qr_code_value', array_filter([$student->qr_code_value, $student->student_id_number])), $student);
    }

    /**
     * Links every scan in the query whose value is a registered QR or student ID number.
     * People outside the event's audience, and values that fit two accounts, stay pending.
     */
    public function match(Builder $pendingLinks, User $actor): int
    {
        $matched = 0;

        $pendingLinks->where('status', 'pending')
            ->with(['event', 'participationScope'])
            ->reorder()
            ->chunkById(200, function (Collection $links) use ($actor, &$matched): void {
                $values = $links->pluck('qr_code_value')->unique()->values()->all();
                $students = User::query()
                    ->where(fn (Builder $query) => $query->whereIn('qr_code_value', $values)->orWhereIn('student_id_number', $values))
                    ->get();

                foreach ($links as $link) {
                    $owners = $students->filter(fn (User $student): bool => in_array($link->qr_code_value, [$student->qr_code_value, $student->student_id_number], true));

                    if ($owners->count() === 1
                        && $this->participationScopes->canResolveStudentForPendingLink($link, $owners->first(), $actor)
                        && $this->link($link, $owners->first(), $actor, 'Matched to the registered QR or student ID.', automatic: true)) {
                        $matched++;
                    }
                }
            });

        return $matched;
    }
}
