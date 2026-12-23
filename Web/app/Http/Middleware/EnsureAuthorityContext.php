<?php

namespace App\Http\Middleware;

use App\Services\AdminScopeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthorityContext
{
    public function __construct(private readonly AdminScopeService $adminScopes) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()) {
            if ($this->adminScopes->lacksAuthorityAssignment($request->user())) {
                // Both pages people land on after signing in, so a lapsed role never opens on an error page.
                if ($request->isMethod('GET') && $request->routeIs('dashboard', 'dashboard.workflow-tasks.index')) {
                    return redirect()->guest(route('authority-context.index'));
                }

                abort(403, 'No active role is assigned to this account.');
            }

            if ($this->adminScopes->requiresSelection($request->user())) {
                return redirect()->guest(route('authority-context.index'));
            }
        }

        return $next($request);
    }
}
