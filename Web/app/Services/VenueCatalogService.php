<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueBuilding;
use App\Notifications\EventWorkflowNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class VenueCatalogService
{
    private const COPIES = ['campus_location', 'college_id', 'managing_office'];

    private const SPACE_FIELDS = ['name', 'inquiry_instructions'];

    public function createBuilding(User $actor, array $data, array $custodianAssignmentIds = []): VenueBuilding
    {
        return $this->saveBuilding(null, $actor, $data, $custodianAssignmentIds, 'building-created');
    }

    public function updateBuilding(VenueBuilding $building, User $actor, array $data, ?array $custodianAssignmentIds = null): VenueBuilding
    {
        return $this->saveBuilding($building, $actor, $data, $custodianAssignmentIds, 'building-updated');
    }

    public function retireBuilding(VenueBuilding $building, User $actor): VenueBuilding
    {
        return $this->saveBuilding($building, $actor, [], null, 'building-retired');
    }

    public function reactivateBuilding(VenueBuilding $building, User $actor): VenueBuilding
    {
        return $this->saveBuilding($building, $actor, [], null, 'building-reactivated');
    }

    private function saveBuilding(?VenueBuilding $building, User $actor, array $data, ?array $ids, string $action): VenueBuilding
    {
        $this->authorize($actor);

        return $this->save(function () use ($building, $actor, $data, $ids, $action): VenueBuilding {
            $record = $building ? VenueBuilding::lockForUpdate()->findOrFail($building->id) : new VenueBuilding;
            $record->fill(Arr::only($data, [...self::COPIES, ...self::SPACE_FIELDS]));
            $record->fill($this->lifecycle($action));
            $record->save();
            if ($building && $record->wasChanged(self::COPIES)) {
                $record->spaces()->update($record->only(self::COPIES) + ['normalized_campus' => $record->normalized_campus]);
            }
            if ($ids !== null) {
                $this->syncCustodians($record, $actor, $ids);
            }
            $this->auditAndNotify($actor, $record, $action);

            return $record;
        });
    }

    private function syncCustodians(VenueBuilding $building, User $actor, array $ids): void
    {
        Validator::make(['custodian_assignment_ids' => $ids], ['custodian_assignment_ids.*' => ['required', 'uuid']])->validate();
        $ids = array_values(array_unique($ids));
        if (AdminAssignment::currentVenueCustodian()->whereKey($ids)->lockForUpdate()->pluck('id')->count() !== count($ids)) {
            throw ValidationException::withMessages(['custodian_assignment_ids' => 'Choose currently effective Venue Custodian assignments.']);
        }

        $former = $building->custodianAssignments()->pluck('user_id');
        $changes = $building->custodianAssignments()->sync($ids);
        if ($changes['attached'] || $changes['detached']) {
            $this->pauseFormerCustodians($former);
            $this->auditAndNotify($actor, $building, 'building-custody-changed', $changes);
        }
    }

    public function createSpace(VenueBuilding $building, User $actor, array $data): Venue
    {
        return $this->save(function () use ($building, $actor, $data): Venue {
            $building = VenueBuilding::lockForUpdate()->findOrFail($building->id);
            $this->authorize($actor, $building->id);
            $space = $building->spaces()->create(Arr::only($data, self::SPACE_FIELDS) + $building->only(self::COPIES) + ['is_active' => true]);
            $this->auditAndNotify($actor, $space, 'venue-created');

            return $space;
        });
    }

    public function updateSpace(Venue $space, User $actor, array $data): Venue
    {
        return $this->saveSpace($space, $actor, 'venue-updated', Arr::only($data, self::SPACE_FIELDS));
    }

    public function retireSpace(Venue $space, User $actor): Venue
    {
        return $this->saveSpace($space, $actor, 'venue-retired');
    }

    public function reactivateSpace(Venue $space, User $actor): Venue
    {
        return $this->saveSpace($space, $actor, 'venue-reactivated');
    }

    private function saveSpace(Venue $space, User $actor, string $action, array $data = []): Venue
    {
        return $this->save(function () use ($space, $actor, $action, $data): Venue {
            $space = Venue::lockForUpdate()->findOrFail($space->id);
            $this->authorize($actor, $space->building_id);
            $space->update($data + $this->lifecycle($action));
            $this->auditAndNotify($actor, $space, $action);

            return $space;
        });
    }

    public function moveSpace(Venue $space, VenueBuilding $target, User $actor): Venue
    {
        $this->authorize($actor);

        return $this->save(function () use ($space, $target, $actor): Venue {
            $target = VenueBuilding::lockForUpdate()->findOrFail($target->id);
            $space = Venue::lockForUpdate()->findOrFail($space->id);
            $previous = $space->building_id;
            $former = $space->custodianAssignments()->pluck('user_id');
            $space->building()->associate($target);
            $space->fill($target->only(self::COPIES))->save();
            $this->pauseFormerCustodians($former);
            $this->auditAndNotify($actor, $space, 'venue-moved', ['previous_building_id' => $previous]);

            return $space;
        });
    }

    /** @return Collection<int, Event> */
    public function upcomingEvents(Venue $space): Collection
    {
        $space = Venue::findOrFail($space->id);
        $this->authorize(auth()->user(), $space->building_id);

        return $space->events()
            ->whereIn('status', [Event::STATUS_APPROVED, Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW])
            ->where(fn ($query) => $query->whereDate('end_date', '>=', today())
                ->orWhereDate('start_date', '>=', today())
                ->orWhereHas('eventDays', fn ($days) => $days->whereDate('date', '>=', today())))
            ->orderBy('start_date')->get();
    }

    private function authorize(?User $actor, ?string $buildingId = null): void
    {
        if ($actor?->fresh()?->can('manage-venues')) {
            return;
        }
        if ($actor && $buildingId && VenueBuilding::inCustodyOf($actor)->whereKey($buildingId)->exists()) {
            return;
        }

        throw new AuthorizationException;
    }

    private function lifecycle(string $action): array
    {
        return match ($action) {
            'building-retired', 'venue-retired' => ['is_active' => false, 'retired_at' => now()],
            'building-created', 'building-reactivated', 'venue-reactivated' => ['is_active' => true, 'retired_at' => null],
            default => [],
        };
    }

    private function pauseFormerCustodians(Collection $users): void
    {
        foreach ($users->unique() as $userId) {
            app(ProposalWorkflowTaskService::class)->pauseIneligibleCustodianTasks($userId);
        }
    }

    private function save(callable $callback): Venue|VenueBuilding
    {
        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'buildings_name_campus_unique') || str_contains($message, 'venue_buildings.normalized_name')) {
                throw ValidationException::withMessages(['name' => VenueBuilding::DUPLICATE_NAME_MESSAGE]);
            }
            if (str_contains($message, 'venues_building_id_normalized_name_unique') || str_contains($message, 'venues.building_id, venues.normalized_name')) {
                throw ValidationException::withMessages(['name' => Venue::DUPLICATE_NAME_MESSAGE]);
            }

            throw $exception;
        }
    }

    private function auditAndNotify(User $actor, Venue|VenueBuilding $venue, string $action, array $changes = []): void
    {
        AuditLog::create([
            'target_id' => $venue->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => $changes + [
                'building_id' => $venue instanceof Venue ? $venue->building_id : $venue->id,
                'venue_name' => $venue->name,
                'college_id' => $venue->college_id,
                'inquiry_instructions' => $venue->inquiry_instructions,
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
                'severity' => str_ends_with($action, '-retired') ? 'warning' : 'info',
                'needs_action' => false,
            ]));
        });
    }
}
