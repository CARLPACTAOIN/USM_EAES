<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\ParticipantPermitVersion;
use App\Services\AdminScopeService;
use App\Services\ParticipationScopeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ParticipantPermitController extends Controller
{
    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly ParticipationScopeService $scopes,
    ) {}

    public function history(Request $request, Event $event, EventParticipationScope $participationScope): View
    {
        $this->authorizeScope($request, $event, $participationScope);

        return view('dashboard.events.participant-permit-history', [
            'event' => $event,
            'scope' => $participationScope,
            'versions' => $participationScope->permitVersions()->with('parentPermitVersion')->get(),
        ]);
    }

    public function certificate(Request $request, Event $event, EventParticipationScope $participationScope, ?ParticipantPermitVersion $participantPermitVersion = null): Response
    {
        $this->authorizeScope($request, $event, $participationScope);
        $version = $participantPermitVersion ?? $participationScope->currentPermitVersion;
        abort_unless($version && $version->event_participation_scope_id === $participationScope->id, 404);

        return Pdf::loadView('dashboard.events.permit-certificate', [
            'permitVersion' => $version->parentPermitVersion,
            'participantPermit' => $version,
            'role' => 'participant',
        ])->download('participant-permit-v'.$version->version_number.'.pdf');
    }

    private function authorizeScope(Request $request, Event $event, EventParticipationScope $scope): void
    {
        abort_unless($scope->event_id === $event->id && $scope->isParticipant(), 404);
        $authority = $this->adminScopes->forUser($request->user());
        $scope->setRelation('event', $event);

        abort_unless($event->status !== Event::STATUS_DRAFT && ($authority?->isSuperAdmin()
            || ($event->organization_id && $authority?->organizationId === $event->organization_id && $authority->canAccessEvent($event))
            || ((! $scope->organization_id || $authority?->organizationId === $scope->organization_id)
                && $this->scopes->authorityCanManageScope($authority, $scope, forParticipantPpa: true))), 403);
    }
}
