<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class EventExportData
{
    /**
     * Build the shared export payload used by PDF and spreadsheet exports.
     *
     * @return array<string, mixed>
     */
    public static function build(Event $event, User $generatedBy): array
    {
        $event->load([
            'schoolYear',
            'organization.college',
            'parentEvent.organization',
            'evaluationFormVersion',
            'participationScopes.organization',
            'participationScopes.college',
            'eventDays' => fn ($query) => $query->orderBy('day_number'),
            'attendanceRecords' => fn ($query) => $query
                ->with(['student.organization', 'student.organizationMemberships.program', 'student.organizationMemberships.department', 'student.organizationMemberships.organization', 'eventDay', 'eventDaySession', 'participationScope.organization'])
                ->orderBy('created_at'),
            'evaluations' => fn ($query) => $query
                ->with(['student.organization', 'student.organizationMemberships.program', 'student.organizationMemberships.department', 'student.organizationMemberships.organization'])
                ->orderBy('submitted_at'),
        ]);

        $generatedAt = now()->timezone(config('app.timezone'));
        $questions = EventEvaluationForm::questionMapForEvent($event);
        $evaluationsByStudent = $event->evaluations->keyBy('student_id');

        $summaryRows = self::summaryRows($event, $generatedBy, $generatedAt);
        $attendanceRows = self::attendanceRows($event, $event->attendanceRecords, $evaluationsByStudent);
        $openEndedQuestions = EventEvaluationForm::openEndedMapForEvent($event);
        $evaluationRows = [['Question', $openEndedQuestions === [] ? 'Average rating' : 'Result']];
        foreach ($questions as $key => $question) {
            if (isset($openEndedQuestions[$key])) {
                // Aggregate only: individual written answers never leave the event-scoped view.
                $answered = $event->evaluations->filter(fn (Evaluation $evaluation): bool => filled($evaluation->text_answers[$key] ?? null))->count();
                $evaluationRows[] = [$question['label'], $answered.' written '.Str::plural('answer', $answered)];

                continue;
            }

            $scores = $event->evaluations
                ->map(fn (Evaluation $evaluation) => $evaluation->section_scores[$key] ?? null)
                ->filter(fn ($score) => is_numeric($score));
            $evaluationRows[] = [
                $question['label'],
                $scores->isNotEmpty() ? (string) round($scores->avg(), 2) : 'N/A',
            ];
        }

        return [
            'event' => $event,
            'generated_by' => $generatedBy,
            'generated_at' => $generatedAt,
            'questions' => $questions,
            'summary_rows' => $summaryRows,
            'attendance_rows' => $attendanceRows,
            'evaluation_rows' => $evaluationRows,
            'attendance_records' => $event->attendanceRecords,
        ];
    }

    public static function filename(Event $event, string $suffix, string $extension): string
    {
        $slug = Str::slug($event->title) ?: 'event';

        return "{$slug}-{$suffix}-".now()->format('Ymd-His').".{$extension}";
    }

    /**
     * @return list<list<string>>
     */
    private static function summaryRows(Event $event, User $generatedBy, CarbonInterface $generatedAt): array
    {
        // The approved PPA packet is the source of truth; legacy event JSON is only a fallback (walkthrough F-079).
        $packet = $event->canonicalPpaPacket;
        $target = array_filter([
            'implementing_office' => $packet?->implementing_office,
            'collaborating_office' => $packet?->collaborating_office,
            'target_participants' => is_array($packet?->beneficiaries) ? implode(', ', $packet->beneficiaries) : $packet?->beneficiaries,
        ], 'filled') + ($event->target_demographics ?? []);
        $budget = array_filter([
            'source_of_fund' => $packet?->source_of_fund,
            'budget_cost' => $packet?->budget_cost,
        ], fn ($value): bool => $value !== null && $value !== '') + ($event->budget_allocations ?? []);

        $schoolYearLabel = data_get($event->governance_snapshots, 'metadata.school_year_label')
            ?: $event->schoolYear?->label
            ?: 'N/A';
        $collegeName = $event->college_name_snapshot
            ?: data_get($event->governance_snapshots, 'college_name_snapshot')
            ?: $event->organization?->college?->name
            ?: 'N/A';
        $departmentName = $event->department_name_snapshot
            ?: data_get($event->governance_snapshots, 'department_name_snapshot')
            ?: $event->department?->name
            ?: $event->organization?->department?->name
            ?: 'N/A';
        $programName = $event->program_name_snapshot
            ?: data_get($event->governance_snapshots, 'program_name_snapshot')
            ?: $event->program?->name
            ?: 'N/A';
        $organizerName = $event->organization_name_snapshot
            ?: data_get($event->governance_snapshots, 'organization_name_snapshot')
            ?: trim(($event->organization?->acronym ? "{$event->organization->acronym} - " : '').($event->organization?->name ?? 'N/A'));
        $proponentName = $event->proponent_name_snapshot
            ?: data_get($event->governance_snapshots, 'proponent_name_snapshot')
            ?: 'N/A';

        return [
            ['Field', 'Value'],
            ['Event', $event->title],
            ['School year', $schoolYearLabel],
            ['Organizer', $organizerName],
            ['College', $collegeName],
            ['Department', $departmentName],
            ['Program', $programName],
            ['Proponent', $proponentName],
            ['Parent permit', $event->parentEvent ? "{$event->parentEvent->organization?->acronym} - {$event->parentEvent->title}" : 'None'],
            ['Status', self::label($event->status)],
            ['PPA category', self::label($event->proposal_category ?? 'activity')],
            ['Start date', self::formatDate($event->start_date)],
            ['End date', self::formatDate($event->end_date)],
            ['Location type', self::label($event->location_type)],
            ['Location details', $event->location_details ?: 'N/A'],
            ['Implementing office', $target['implementing_office'] ?? 'N/A'],
            ['Collaborating office', $target['collaborating_office'] ?? 'N/A'],
            ['Target participants', $target['target_participants'] ?? 'N/A'],
            ['Source of fund', $budget['source_of_fund'] ?? 'N/A'],
            ['Budget / cost', isset($budget['budget_cost']) ? Number::currency((float) $budget['budget_cost'], 'PHP') : 'N/A'],
            ['Resolution number', $event->resolution_number ?: 'N/A'],
            ['Proposal softcopy', $event->proposal_document_original_name ?: 'Not attached'],
            ['Late cutoff policy', $event->event_late_cutoff_min !== null ? $event->event_late_cutoff_min.' minute(s) after start' : 'Participating organization cutoff'],
            ['Participating organizations', (string) $event->participationScopes->count()],
            ['Approved runtime scopes', (string) $event->participationScopes->filter(fn ($scope) => $scope->status === 'active' && (! $scope->ppa_required || $scope->ppa_status === 'approved'))->count()],
            ['Attendance records', (string) $event->attendanceRecords->count()],
            ['Complete attendance records', (string) $event->attendanceRecords->where('completion_status', 'complete')->count()],
            ['Evaluation submissions', (string) $event->evaluations->count()],
            ['Generated by', "{$generatedBy->name} <{$generatedBy->email}>"],
            ['Generated at', self::formatDateTime($generatedAt)],
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @param  Collection<string, Evaluation>  $evaluationsByStudent
     * @return list<list<string>>
     */
    private static function attendanceRows(Event $event, Collection $records, Collection $evaluationsByStudent): array
    {
        $rows = [[
            'Day',
            'Session',
            'Participating organization',
            'Student name',
            'Student ID',
            'Program',
            'Year level',
            'Organization',
            'Time in',
            'Time out',
            'Attendance status',
            'Late cutoff (min)',
            'Left early',
            'Session completion',
            'Evaluation submitted',
        ]];

        $records
            ->sortBy(fn (AttendanceRecord $record) => sprintf(
                '%03d-%03d-%s',
                $record->eventDay?->day_number ?? 999,
                $record->eventDaySession?->session_number ?? 0,
                Str::lower($record->student?->name ?? '')
            ))
            ->each(function (AttendanceRecord $record) use (&$rows, $evaluationsByStudent, $event): void {
                $student = $record->student;
                $membership = $event->school_year_id && $student
                    ? $student->organizationMemberships->firstWhere('school_year_id', $event->school_year_id)
                    : null;
                $programCode = $membership?->program?->code ?: $student?->program_code ?: 'N/A';
                $yearLevel = YearLevels::label($membership?->year_level ?: $student?->year_level);
                $orgAcronym = $membership?->organization?->acronym ?: $student?->organization?->acronym ?: 'N/A';

                $rows[] = [
                    $record->eventDay ? 'Day '.$record->eventDay->day_number : 'N/A',
                    // Session-level reporting (PRD 4.3, walkthrough F-080).
                    $record->eventDaySession?->name ?? 'Whole day',
                    $record->participationScope?->displayName() ?? 'N/A',
                    $student?->name ?? 'N/A',
                    $student?->student_id_number ?? 'N/A',
                    $programCode,
                    $yearLevel,
                    $orgAcronym,
                    self::formatDateTime($record->time_in),
                    self::formatDateTime($record->time_out),
                    self::label($record->society_status),
                    (string) $event->lateCutoffMinutesFor($record->participationScope),
                    self::yesNo($record->left_early),
                    self::label($record->completion_status),
                    self::yesNo($student && $evaluationsByStudent->has($student->id)),
                ];
            });

        if ($records->isEmpty()) {
            $rows[] = ['No attendance records found for this event.', '', '', '', '', '', '', '', '', '', '', '', '', ''];
        }

        return $rows;
    }

    private static function label(?string $value): string
    {
        return $value ? Str::of($value)->replace(['_', '-'], ' ')->title()->toString() : 'N/A';
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    private static function formatDate($value): string
    {
        return $value instanceof CarbonInterface ? $value->format('M d, Y') : 'N/A';
    }

    private static function formatDateTime($value): string
    {
        return $value instanceof CarbonInterface ? $value->format('M d, Y h:i A') : 'N/A';
    }
}
