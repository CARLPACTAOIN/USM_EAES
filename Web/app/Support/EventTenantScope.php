<?php

namespace App\Support;

use App\Models\Event;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminScopeService;

class EventTenantScope
{
    public static function apply($query, User $user): void
    {
        $scope = app(AdminScopeService::class)->forUser($user);
        $query->visibleTo($scope);

        if (! $scope) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($scope->isSuperAdmin()) {
            return;
        }

        if (! $scope->organizationId) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('organization_id', $scope->organizationId);
        self::applySchoolYear($query, $scope);
    }

    public static function applySchoolYear($query, AdminScope $scope): void
    {
        if ($scope->isSuperAdmin()) {
            return;
        }

        $query->whereDoesntHave('schoolYear', fn ($year) => $year->where('status', SchoolYear::STATUS_CLOSED));

        if ($scope->schoolYearId) {
            $query->where(fn ($events) => $events->where('school_year_id', $scope->schoolYearId)->orWhereNull('school_year_id'));
        }
    }

    public static function authorize(Event $event, User $user): void
    {
        $scope = self::authorizeOrganization($event, $user);
        abort_unless($scope->matchesEventSchoolYear($event), 403, 'Access denied. Restricted to your School Year boundary.');
    }

    public static function authorizeOrganization(Event $event, User $user): AdminScope
    {
        $scope = app(AdminScopeService::class)->forUser($user);
        abort_if($event->isInternal() && ! $scope?->canAccessEvent($event), 403);

        if (! $scope) {
            abort(403, 'Access denied. No active admin assignment found.');
        }

        if ($scope->isSuperAdmin()) {
            return $scope;
        }

        if (! $scope->organizationId || $event->organization_id !== $scope->organizationId) {
            abort(403, 'Access denied. Restricted to your organization boundary.');
        }

        return $scope;
    }
}
