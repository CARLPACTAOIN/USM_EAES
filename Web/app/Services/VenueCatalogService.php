<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\EventWorkflowNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VenueCatalogService
{
    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data, array $custodianAssignmentIds = []): Venue
    {
        return $this->save(function () use ($actor, $data, $custodianAssignmentIds): Venue {
            $venue = Venue::create($data + ['is_active' => true]);
            $venue->custodianAssignments()->sync($custodianAssignmentIds);
            $this->auditAndNotify($actor, $venue, 'venue-created');

            return $venue;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Venue $venue, User $actor, array $data, ?array $custodianAssignmentIds = null): Venue
    {
        return $this->save(function () use ($venue, $actor, $data, $custodianAssignmentIds): Venue {
            $venue->update($data);
            if ($custodianAssignmentIds !== null) {
                $formerUsers = $venue->custodianAssignments()->pluck('user_id');
                $venue->custodianAssignments()->sync($custodianAssignmentIds);
                foreach ($formerUsers as $userId) {
                    app(ProposalWorkflowTaskService::class)->pauseIneligibleCustodianTasks($userId);
                }
            }
            $this->auditAndNotify($actor, $venue, 'venue-updated');

            return $venue->fresh('college');
        });
    }

    public function retire(Venue $venue, User $actor): Venue
    {
        $venue->update(['is_active' => false, 'retired_at' => now()]);
        $this->auditAndNotify($actor, $venue, 'venue-retired');

        return $venue;
    }

    public function reactivate(Venue $venue, User $actor): Venue
    {
        $venue->update(['is_active' => true, 'retired_at' => null]);
        $this->auditAndNotify($actor, $venue, 'venue-reactivated');

        return $venue;
    }

    private function save(callable $callback): Venue
    {
        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'venues_normalized_name_campus_unique')
                || str_contains($exception->getMessage(), 'venues.normalized_name, venues.normalized_campus')
                || str_contains($exception->getMessage(), 'venues_name_campus_location_unique')
                || str_contains($exception->getMessage(), 'venues.name, venues.campus_location')) {
                throw ValidationException::withMessages(['name' => Venue::DUPLICATE_NAME_MESSAGE]);
            }

            throw $exception;
        }
    }

    private function auditAndNotify(User $actor, Venue $venue, string $action): void
    {
        AuditLog::create([
            'target_id' => $venue->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => [
                'venue_name' => $venue->name,
                'campus_location' => $venue->campus_location,
                'managing_office' => $venue->managing_office,
                'is_active' => $venue->is_active,
                'custodian_assignment_ids' => $venue->custodianAssignments()->pluck('admin_assignments.id')->all(),
            ],
        ]);

        User::role('Super Admin (OSA)')->get()->each(function (User $recipient) use ($action, $venue): void {
            $recipient->notify(new EventWorkflowNotification([
                'notification_key' => $action.':'.$venue->id.':'.$venue->updated_at?->timestamp,
                'kind' => $action,
                'title' => str($action)->replace('-', ' ')->title()->toString(),
                'body' => $venue->displayName(),
                'action_label' => 'Open venues',
                'action_url' => route('dashboard.venues'),
                'severity' => $action === 'venue-retired' ? 'warning' : 'info',
                'needs_action' => false,
            ]));
        });
    }
}
