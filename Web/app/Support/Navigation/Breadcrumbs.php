<?php

namespace App\Support\Navigation;

use App\Models\Event;
use App\Models\User;
use App\Services\EventAccessGuard;

/**
 * Parent links for the breadcrumb on pages that are not sidebar destinations (docs/ux ROADMAP P1-05).
 */
class Breadcrumbs
{
    /** Query keys that open a dialog on a list page; a back link should not reopen it. */
    private const TRANSIENT_KEYS = ['modal', 'event', 'focus_task'];

    /** @return array{label: string, url?: string} */
    public static function organizationParent(bool $isOsa, bool $isOwnOrganization): array
    {
        return match (true) {
            $isOsa => ['label' => 'Organizations', 'url' => self::back('dashboard.organizations.index')],
            $isOwnOrganization => ['label' => 'Organization'],
            default => ['label' => 'Officer rosters', 'url' => self::back('dashboard.officer-roster-workspace.index')],
        };
    }

    /**
     * The event pages' parent: Events for admin roles (who have it in the sidebar), Approvals for approvers.
     *
     * @return array{label: string, url: string}
     */
    public static function eventsParent(?User $user, array $params = []): array
    {
        if ($user && ! isset($params['school_year']) && ! $user->hasAnyRole(SidebarNavigation::ADMIN_ROLES)) {
            return ['label' => 'Approvals', 'url' => self::back('dashboard.workflow-tasks.index')];
        }

        return ['label' => 'Events', 'url' => self::back('dashboard.events', $params)];
    }

    /** @return array{label: string, url: ?string} */
    public static function event(Event $event, User $user): array
    {
        return [
            'label' => $event->title ?: 'Untitled proposal',
            'url' => app(EventAccessGuard::class)->workspaceUrl($event, $user),
        ];
    }

    /**
     * The list URL to return to. When the person came from that list, its filters (query string) are kept,
     * and remembered for this session so the link survives reloads and form posts on the sub-page.
     */
    public static function back(string $routeName, array $params = []): string
    {
        $base = route($routeName, $params);
        $key = 'breadcrumb.back.'.$routeName;

        $referer = request()->headers->get('referer');
        if ($referer && self::matches($referer, $base, $params)) {
            $clean = self::withoutTransientKeys($referer);
            session()->put($key, $clean);

            return $clean;
        }

        $stored = session($key);

        return is_string($stored) && self::matches($stored, $base, $params) ? $stored : $base;
    }

    private static function matches(string $candidate, string $base, array $params): bool
    {
        $candidateParts = parse_url($candidate);
        $baseParts = parse_url($base);

        if (($candidateParts['host'] ?? null) !== ($baseParts['host'] ?? null)
            || rtrim($candidateParts['path'] ?? '', '/') !== rtrim($baseParts['path'] ?? '', '/')) {
            return false;
        }

        parse_str($candidateParts['query'] ?? '', $query);
        parse_str($baseParts['query'] ?? '', $required);

        foreach ($required as $name => $value) {
            if (($query[$name] ?? null) !== $value) {
                return false;
            }
        }

        // A list opened in another view (for example Participant PPAs) is not this parent.
        return ! (isset($query['workspace']) && ! isset($required['workspace']));
    }

    private static function withoutTransientKeys(string $url): string
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $query = array_diff_key($query, array_flip(self::TRANSIENT_KEYS));
        $base = strtok($url, '?');

        return $query === [] ? $base : $base.'?'.http_build_query($query);
    }
}
