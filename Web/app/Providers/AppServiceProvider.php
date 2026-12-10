<?php

namespace App\Providers;

use App\Models\Evaluation;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\OrganizationMembership;
use App\Models\PendingStudentLink;
use App\Models\ScannerSession;
use App\Models\SchoolYear;
use App\Models\User;
use App\Observers\EventAnalyticsAudienceInvalidationObserver;
use App\Observers\EventAnalyticsCacheInvalidationObserver;
use App\Services\AdminAssignmentService;
use App\Services\AdminScopeService;
use App\Services\EventNotificationService;
use App\Services\OfficerRosters\OfficerRosterAuthorization;
use App\Support\HomeRouteResolver;
use App\Support\Navigation\SidebarNavigation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::observe(EventAnalyticsCacheInvalidationObserver::class);
        EventDay::observe(EventAnalyticsCacheInvalidationObserver::class);
        EventParticipationScope::observe(EventAnalyticsCacheInvalidationObserver::class);
        EventScannerAssignment::observe(EventAnalyticsCacheInvalidationObserver::class);
        ScannerSession::observe(EventAnalyticsCacheInvalidationObserver::class);
        PendingStudentLink::observe(EventAnalyticsCacheInvalidationObserver::class);
        Evaluation::observe(EventAnalyticsCacheInvalidationObserver::class);
        User::observe(EventAnalyticsAudienceInvalidationObserver::class);
        OrganizationMembership::observe(EventAnalyticsAudienceInvalidationObserver::class);

        Gate::define('access-workflow-tasks', [HomeRouteResolver::class, 'canAccessWorkflowTasks']);

        RateLimiter::for('api-login', function (Request $request): Limit {
            return Limit::perMinute(config('services.eaes.rate_limits.login_per_minute'))
                ->by('ip:'.$request->ip());
        });

        RateLimiter::for('api-google-login', function (Request $request): Limit {
            return Limit::perMinute(config('services.eaes.rate_limits.google_login_per_minute'))
                ->by('ip:'.$request->ip());
        });

        RateLimiter::for('api-authenticated', function (Request $request): Limit {
            return Limit::perMinute(config('services.eaes.rate_limits.authenticated_per_minute'))
                ->by($this->apiRateLimitKey($request));
        });

        RateLimiter::for('api-scanner-sync', function (Request $request): Limit {
            return Limit::perMinute(config('services.eaes.rate_limits.scanner_sync_per_minute'))
                ->by($this->apiRateLimitKey($request));
        });

        RateLimiter::for('api-write', function (Request $request): Limit {
            return Limit::perMinute(config('services.eaes.rate_limits.write_per_minute'))
                ->by($this->apiRateLimitKey($request));
        });

        if (config('services.eaes.force_https')) {
            URL::forceScheme('https');
        }

        View::composer(['components.layouts.app', 'dashboard.index'], function ($view): void {
            $summary = [
                'unread_count' => 0,
                'needs_action_count' => 0,
            ];
            $currentAdminScope = null;
            $authorityContexts = collect();
            $rosterOrganizationIds = [];

            if (auth()->check()
                && Schema::hasTable('notifications')
                && Schema::hasTable('event_participation_scopes')
                && Schema::hasColumn('event_participation_scopes', 'invitation_acknowledged_at')) {
                $user = auth()->user();
                $summary = app(EventNotificationService::class)->summaryForUser($user);
            }

            if (auth()->check() && Schema::hasTable('admin_assignments')) {
                $adminScopes = app(AdminScopeService::class);
                $currentAdminScope = $adminScopes->forUser(auth()->user());
                $authorityContexts = $adminScopes->availableAssignmentsFor(auth()->user());
                $user = auth()->user();
                if (! $user->hasRole(AdminAssignmentService::OSA_ROLE)
                    && Schema::hasTable('organization_officer_rosters') && Schema::hasTable('school_years')) {
                    $rosterOrganizationIds = app(OfficerRosterAuthorization::class)
                        ->accessibleOrganizations($user, SchoolYear::active())->pluck('id')->all();
                }
            }

            $view->with([
                'notificationSummary' => $summary,
                'currentAdminScope' => $currentAdminScope,
                'authorityContexts' => $authorityContexts,
                'sidebarNavigation' => app(SidebarNavigation::class)->groupsFor(auth()->user(), $currentAdminScope, $rosterOrganizationIds),
            ]);
        });
    }

    private function apiRateLimitKey(Request $request): string
    {
        $user = $request->user();
        $tokenId = $user?->currentAccessToken()?->getKey() ?? 'session';
        $userId = $user?->getAuthIdentifier() ?? 'guest';

        return sprintf('user:%s:token:%s:ip:%s', $userId, $tokenId, $request->ip());
    }
}
