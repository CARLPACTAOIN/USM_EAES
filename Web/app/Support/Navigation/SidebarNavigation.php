<?php

namespace App\Support\Navigation;

use App\Models\User;
use App\Services\DashboardEventWorkspaceService;
use App\Services\SidebarBadgeService;
use App\Services\VenueAvailabilityService;
use App\Support\AdminScope;

/**
 * The sidebar's groups and items for one user (docs/ux/INFORMATION-ARCHITECTURE.md §2).
 *
 * Visibility only decides what the sidebar shows; every route keeps its own middleware.
 *
 * @phpstan-type NavItem array{route: string, label: string, active: list<string>, icon: string, badge?: string, parameters?: array<string, string>}
 * @phpstan-type NavGroup array{label: ?string, items: list<NavItem>}
 */
class SidebarNavigation
{
    public const ADMIN_ROLES = ['Super Admin (OSA)', 'USG Admin', 'LSG Admin', 'Society Admin', 'Academic Unit Admin', 'Office Event Admin', 'HR Admin'];

    /** Approvers without an admin or student role who may open the notifications page. */
    public const APPROVER_NOTIFICATION_ROLES = ['Faculty', 'Chief Security', 'Venue Custodian'];

    private const ICONS = [
        'home' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        'calendar' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        'checklist' => 'M9 6.75h11.25M9 12h11.25M9 17.25h11.25M4.5 6.75l1.5 1.5 2.25-3M4.5 12l1.5 1.5 2.25-3M4.5 17.25l1.5 1.5 2.25-3',
        'building' => 'M4 20h16M6 20V8l6-4 6 4v12M9 12h6m-6 4h6',
        'link' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1',
        'chart' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
        'profile' => 'M3.75 21h16.5M4.5 3h15l-.75 18H5.25L4.5 3zm3.75 4.5h7.5m-7.5 4h7.5m-7.5 4h4',
        'roster' => 'M9 6h11M9 12h11M9 18h11M4 6h1M4 12h1M4 18h1',
        'people' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
        'school-year' => 'M8 3v4m8-4v4M4 10h16M6 5h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2z',
        'structure' => 'M3 7h18M5 7v13m14-13v13M3 20h18M9 11v5m6-5v5M3 7l9-4 9 4',
        'route' => 'M9 6.75h11.25M9 12h11.25M9 17.25h11.25M3.75 6.75h.008v.008H3.75V6.75zm0 5.25h.008v.008H3.75V12zm0 5.25h.008v.008H3.75v-.008z',
        'person' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        'evaluation' => 'M9 5h6m-7 4h8m-9 4h5m-6 8h12a2 2 0 0 0 2-2V7.5L14.5 2H6a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2z',
        'bell' => 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1',
    ];

    /**
     * @param  list<string>  $rosterOrganizationIds
     * @return list<NavGroup>
     */
    public function groupsFor(?User $user, ?AdminScope $currentAdminScope, array $rosterOrganizationIds): array
    {
        if (! $user) {
            return [];
        }

        $isOsa = $user->hasEffectiveOsaAuthority();
        $isAdmin = $user->hasAnyRole(self::ADMIN_ROLES);
        $isStudent = $user->hasRole('Student');
        $organizationId = $currentAdminScope?->organizationId;
        $hasOrganizationPage = in_array($organizationId, $rosterOrganizationIds, true);
        $hasOfficerRosterAccess = $rosterOrganizationIds !== [];

        $showRosterList = $hasOfficerRosterAccess && (! $hasOrganizationPage || count($rosterOrganizationIds) > 1);
        $roster = $this->item('dashboard.officer-roster-workspace.index', 'Officer rosters', ['dashboard.officer-roster-workspace.*'], 'roster', SidebarBadgeService::ROSTERS);
        $approvals = $this->item('dashboard.workflow-tasks.index', 'Approvals', ['dashboard.workflow-tasks*'], 'checklist', SidebarBadgeService::APPROVALS);

        $isCustodian = app(VenueAvailabilityService::class)->canViewCustodianSchedule($user);
        $venueSchedule = $isCustodian
            ? $this->item('dashboard.venue-schedule', 'Venue schedule', ['dashboard.venue-schedule'], 'building')
            : null;
        $mySpaces = $isCustodian
            ? $this->item('dashboard.my-spaces', 'My spaces', ['dashboard.my-spaces'], 'structure')
            : null;

        if ($isAdmin) {
            $groups = [
                // Home and the event work sit together without a caption: a heading reading "Events"
                // directly above the Events link repeated itself and cost a row on short windows.
                $this->group(null, [
                    $this->item('dashboard', 'Home', ['dashboard'], 'home', SidebarBadgeService::HOME),
                    $this->item('dashboard.events', 'Events', ['dashboard.events*', 'dashboard.internal-events*'], 'calendar', $isOsa ? null : SidebarBadgeService::EVENTS),
                    $approvals,
                    $user->can('create-proposals')
                        ? $this->item('dashboard.venue-availability', 'Venue availability', ['dashboard.venue-availability*'], 'building')
                        : null,
                    $venueSchedule,
                    $mySpaces,
                ]),
                $this->group('Attendance', [
                    $this->item('dashboard.pending-links', 'Unlinked scans', ['dashboard.pending-links*'], 'link', $isOsa ? null : SidebarBadgeService::UNLINKED_SCANS),
                    $this->item('dashboard.analytics', 'Analytics', ['dashboard.analytics*'], 'chart'),
                ]),
            ];

            if ($isOsa) {
                $groups[] = $this->group('People and organizations', [
                    $this->item('dashboard.organizations.index', 'Organizations', ['dashboard.organizations.*', 'dashboard.officer-roster-workspace.*'], 'profile'),
                    $this->item('dashboard.admin-users', 'Access and appointments', ['dashboard.admin-users*', 'dashboard.admin-access*'], 'people'),
                    $this->item('dashboard.student-ids', 'Student IDs', ['dashboard.student-ids*'], 'person'),
                ]);
                $groups[] = $this->group('Setup', [
                    $this->item('dashboard.school-years.workspace.index', 'School years', ['dashboard.school-years.workspace.*'], 'school-year'),
                    $this->item('dashboard.departments.workspace.index', 'Academic structure', ['dashboard.departments.workspace.*', 'dashboard.programs.workspace.*'], 'structure'),
                    $this->item('dashboard.venues', 'Venues', ['dashboard.venues*'], 'building'),
                    $this->item('dashboard.proposal-process-templates.index', 'Approval routes', ['dashboard.proposal-process-templates*', 'dashboard.proposal-process-template-versions*'], 'route'),
                ]);
            } else {
                $groups[] = $this->group('Organization', [
                    $hasOrganizationPage
                        // The organization page leads to its roster, so it carries the roster badge when there is no roster list.
                        ? $this->item('dashboard.organizations.show', 'Organization', ['dashboard.organizations.show'], 'profile', $showRosterList ? null : SidebarBadgeService::ROSTERS, ['organization' => $organizationId])
                        : null,
                    $showRosterList ? $roster : null,
                ]);
            }

            if ($isStudent) {
                $groups[] = $this->studentPortal();
            }
        } elseif ($isStudent) {
            $groups = [
                $this->studentPortal(),
                $this->group('Organization', [$hasOfficerRosterAccess ? $roster : null]),
            ];
        } else {
            // Approvers without an admin or student role, such as advisers, deans, and venue custodians.
            $latestHistoricalYear = $user->hasRole('Faculty')
                ? app(DashboardEventWorkspaceService::class)->historicalSchoolYearsFor($user)->first()
                : null;
            $groups = [
                $this->group(null, [
                    $approvals,
                    $venueSchedule,
                    $mySpaces,
                    $latestHistoricalYear
                        ? $this->item('dashboard.events', 'Event history', ['dashboard.events*'], 'calendar', parameters: ['school_year' => $latestHistoricalYear->id])
                        : null,
                    $user->hasAnyRole(self::APPROVER_NOTIFICATION_ROLES)
                        ? $this->item('dashboard.notifications', 'Notifications', ['dashboard.notifications*'], 'bell')
                        : null,
                    $this->item('account.show', 'My account', ['account.show'], 'person'),
                ]),
                $this->group('Organization', [$hasOfficerRosterAccess ? $roster : null]),
            ];
        }

        return array_values(array_filter($groups, fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * @return NavGroup
     */
    private function studentPortal(): array
    {
        return $this->group('Student portal', [
            $this->item('portal', 'Portal home', ['portal'], 'home'),
            $this->item('portal.profile', 'My profile', ['portal.profile*'], 'person', SidebarBadgeService::PROFILE),
            $this->item('portal.evaluations', 'Evaluations', ['portal.evaluations', 'portal.evaluation'], 'evaluation', SidebarBadgeService::EVALUATIONS),
        ]);
    }

    /**
     * @param  list<array<string, mixed>|null>  $items
     * @return NavGroup
     */
    private function group(?string $label, array $items): array
    {
        return ['label' => $label, 'items' => array_values(array_filter($items))];
    }

    /**
     * @param  list<string>  $active
     * @param  array<string, string>  $parameters
     * @return NavItem
     */
    private function item(string $route, string $label, array $active, string $icon, ?string $badge = null, array $parameters = []): array
    {
        return array_filter([
            'route' => $route,
            'label' => $label,
            'active' => $active,
            'icon' => self::ICONS[$icon],
            'badge' => $badge,
            'parameters' => $parameters ?: null,
        ], fn ($value) => $value !== null);
    }
}
