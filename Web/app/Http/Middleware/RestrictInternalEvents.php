<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AttendanceSyncController;
use App\Models\Event;
use App\Services\AdminScopeService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RestrictInternalEvents
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->route('event') || $request->route()->getControllerClass() === AttendanceSyncController::class) {
            return $next($request);
        }

        $event = $request->route('event');
        if (is_string($event) && Str::isUuid($event)) {
            $event = Event::find($event);
        }

        if ($event instanceof Event && $event->isInternal()) {
            $scope = app(AdminScopeService::class)->forUser($request->user());
            abort_unless($scope?->canAccessEvent($event), 403);
            abort_unless($request->routeIs(
                'dashboard.internal-events.*', 'api.internal-events.*', 'dashboard.events.show',
                'dashboard.events.scanner-*', 'dashboard.events.attendance-policy',
                'dashboard.events.analytics*', 'dashboard.events.exports.attendance.*',
            ) || $request->route()->getControllerClass() === AnalyticsController::class, 403);
        }

        return $next($request);
    }
}
