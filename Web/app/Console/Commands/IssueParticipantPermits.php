<?php

namespace App\Console\Commands;

use App\Models\EventParticipationScope;
use App\Services\ParticipantPermitService;
use Illuminate\Console\Command;

class IssueParticipantPermits extends Command
{
    protected $signature = 'eaes:issue-participant-permits {--apply : Issue the missing permits}';

    protected $description = 'Find approved participant PPAs eligible for a permit under the current parent permit';

    public function handle(ParticipantPermitService $permits): int
    {
        $scopes = $permits->approvedScopes()
            ->whereDoesntHave('permitVersions')
            ->whereHas('event.currentPermitVersion');

        if (! $this->option('apply')) {
            $this->info('Dry run: '.$scopes->count().' approved participant scopes eligible for a permit.');

            return self::SUCCESS;
        }

        $issued = 0;
        $scopes->eachById(function (EventParticipationScope $scope) use ($permits, &$issued): void {
            if ($permits->issueApprovedScope($scope)?->wasRecentlyCreated) {
                $issued++;
            }
        });
        $this->info("Issued {$issued} participant permits.");

        return self::SUCCESS;
    }
}
