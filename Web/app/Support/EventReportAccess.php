<?php

namespace App\Support;

use App\Models\AdminAssignment;
use App\Models\Event;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminScopeService;
use App\Services\OfficerRosters\OfficerRosterAuthorization;

class EventReportAccess
{
    /** Returns whether the report needs the Adviser privacy restrictions. */
    public static function authorize(Event $event, User $user): bool
    {
        if (self::isAdviserViewer($event, $user)) {
            return true;
        }

        if (! self::canViewHistory($event, $user)) {
            EventTenantScope::authorize($event, $user);
        }

        return false;
    }

    public static function canViewHistory(Event $event, User $user): bool
    {
        if ($event->isInternal()) {
            return false;
        }

        if ($user->hasEffectiveOsaAuthority() || ! $event->organization_id
            || $event->status === Event::STATUS_DRAFT || ! $event->isFromClosedSchoolYear()) {
            return false;
        }

        return self::currentOfficerOrganizationId($user, SchoolYear::active()) === $event->organization_id
            || self::isAdviserViewer($event, $user);
    }

    public static function historicalOrganizationIds(User $user, SchoolYear $activeYear): array
    {
        $authorization = app(OfficerRosterAuthorization::class);
        $advisedOrganizationIds = $authorization->adviserAppointments($activeYear)
            ->where('user_id', $user->id)
            ->with('organization')
            ->get()->pluck('organization')->filter()->unique('id')
            ->filter(fn ($organization) => $authorization->isEligibleAdviser($user, $organization, $activeYear))
            ->pluck('id')->all();

        return array_values(array_unique(array_filter([
            self::currentOfficerOrganizationId($user, $activeYear), ...$advisedOrganizationIds,
        ])));
    }

    public static function isAdviserViewer(Event $event, User $user): bool
    {
        if ($event->isInternal()) {
            return false;
        }

        $event->loadMissing('organization');

        if ($user->hasEffectiveOsaAuthority() || ! $event->organization || $event->status === Event::STATUS_DRAFT) {
            return false;
        }

        $schoolYear = $event->school_year_id && ! $event->isFromClosedSchoolYear()
            ? $event->schoolYear
            : SchoolYear::active();

        return app(OfficerRosterAuthorization::class)->isEligibleAdviser($user, $event->organization, $schoolYear);
    }

    private static function currentOfficerOrganizationId(User $user, ?SchoolYear $activeYear): ?string
    {
        $assignment = app(AdminScopeService::class)->forUser($user)?->assignment;

        return $activeYear && $assignment?->school_year_id === $activeYear->id
            && $assignment->source_type === AdminAssignment::SOURCE_VERIFIED_OFFICER
            ? $assignment->organization_id
            : null;
    }
}
