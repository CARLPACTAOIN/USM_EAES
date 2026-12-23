<?php

namespace App\Services;

use App\Models\Event;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Builds Home's "Waiting for you" list from conditions the app already computes elsewhere:
 * the approvals inbox, the participation-scope action items, the events workspace's
 * attendance-rules warning, and OSA's assignment-failure alerts. It adds no new rule.
 */
class HomeAttentionService
{
    public const ASSIGNMENT_FAILED_KIND = 'proposal_workflow_assignment_failed';

    /** Item kinds acted on from the Approvals page. */
    public const APPROVAL_KINDS = ['approval_task', 'reassignment'];

    /** Item kinds acted on from the Events page. */
    public const EVENT_KINDS = ['returned_proposal', 'invitation', 'attendance_rules'];

    /** Event statuses for which the events workspace flags missing attendance rules. */
    private const RULES_STATUSES = ['draft', 'revision_requested', 'submitted', 'approved'];

    /** Reviewer roles filled from the organization's officer roster (ProposalWorkflowAssignmentResolver::REVIEWER_ROLES). */
    private const ROSTER_ROLES = ['proponent', 'organization_head', 'adviser'];

    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly ProposalWorkflowTaskService $tasks,
        private readonly EventNotificationService $notifications,
        private readonly DashboardEventWorkspaceService $workspace,
        private readonly EventAccessGuard $eventAccess,
    ) {}

    /**
     * @return Collection<int, array{kind: string, label: string, title: string, event_url: ?string, detail: ?string, url: string, action: string}>
     */
    public function itemsFor(User $user): Collection
    {
        $adminScope = $this->adminScopes->forUser($user);
        $isOsa = $user->hasEffectiveOsaAuthority();

        $items = collect();

        foreach ($this->tasks->availableTasksFor($user) as $task) {
            $items->push($this->taskItem($user, $task, 'approval_task', 'Approval task', 'Review'));
        }

        if ($isOsa) {
            foreach ($this->tasks->needsReassignmentFor($user) as $task) {
                $items->push($this->taskItem($user, $task, 'reassignment', 'Approval task needs reassignment', 'Reassign'));
            }

            $user->unreadNotifications()
                ->latest()
                ->get()
                ->filter(fn ($notification): bool => data_get($notification->data, 'kind') === self::ASSIGNMENT_FAILED_KIND)
                ->each(fn ($notification) => $items->push($this->assignmentFailureItem($user, $notification)));

            return $items->values();
        }

        // Returned proposals, invitations, and participant PPAs that need this organization.
        $scopeItems = $this->notifications->needsActionItemsForUser($user, PHP_INT_MAX);
        $events = Event::with('organization')->whereKey($scopeItems->pluck('event_id')->unique()->all())->get()->keyBy('id');

        foreach ($scopeItems as $item) {
            $event = $events->get($item['event_id']);
            $items->push([
                'kind' => $item['label'] === 'Proposal revision requested' ? 'returned_proposal' : 'invitation',
                'label' => match ($item['label']) {
                    'Proposal revision requested' => 'Proposal returned for revision',
                    'Invitation needs acknowledgement' => 'Invitation to acknowledge',
                    default => 'Participant PPA to complete',
                },
                'title' => (string) $item['event_title'],
                'event_url' => $event ? $this->eventAccess->workspaceUrl($event, $user) : null,
                'detail' => $item['participant_name'],
                'url' => $item['url'],
                'action' => $item['label'] === 'Proposal revision requested' ? 'Revise' : 'Open',
            ]);
        }

        if ($user->can('create-proposals') && $adminScope?->organizationId) {
            // Same condition as the events workspace's $attendanceRulesMissing (P1-04).
            Event::query()->visibleTo(null)
                ->with(['eventDays', 'organization'])
                ->where('organization_id', $adminScope->organizationId)
                ->whereNull('event_late_cutoff_min')
                ->whereIn('status', self::RULES_STATUSES)
                ->orderBy('start_date')
                ->get()
                ->reject(fn (Event $event): bool => $this->workspace->attendancePolicyLocked($event))
                ->each(function (Event $event) use ($items, $user): void {
                    $url = $this->eventAccess->workspaceUrl($event, $user);
                    $items->push([
                        'kind' => 'attendance_rules',
                        'label' => 'Setup needed: attendance rules',
                        'title' => $event->title,
                        'event_url' => $url,
                        'detail' => $event->start_date ? 'Starts '.$event->start_date->format('M j, Y') : null,
                        'url' => $url ? $url.'#attendance' : route('dashboard.events'),
                        'action' => 'Set rules',
                    ]);
                });
        }

        return $items->values();
    }

    /**
     * The same items, computed once per request: Home's list and several sidebar badges read them together.
     *
     * @return Collection<int, array{kind: string, label: string, title: string, event_url: ?string, detail: ?string, url: string, action: string}>
     */
    public function itemsForRequest(User $user): Collection
    {
        $attributes = request()->attributes;
        $key = self::class.':'.$user->id;

        if (! $attributes->has($key)) {
            $attributes->set($key, $this->itemsFor($user));
        }

        return $attributes->get($key);
    }

    /**
     * An assignment failure has no resolved state, so it stays until OSA dismisses it (marks the alert read).
     * The link goes to where the missing person is appointed: the officer roster for organization roles,
     * Access and appointments for institutional ones (Q-04).
     *
     * @return array{kind: string, label: string, title: string, event_url: ?string, detail: ?string, url: string, action: string, dismiss_url: string}
     */
    private function assignmentFailureItem(User $user, DatabaseNotification $notification): array
    {
        $roleKey = (string) data_get($notification->data, 'role_key');
        $event = Event::find(data_get($notification->data, 'event_id'));
        $organizationId = in_array($roleKey, self::ROSTER_ROLES, true) ? $event?->organization_id : null;

        return [
            'kind' => 'assignment_failed',
            'event_url' => $event ? $this->eventAccess->workspaceUrl($event, $user) : null,
            'label' => 'Approval route could not assign a reviewer',
            'title' => (string) data_get($notification->data, 'event_title', 'Event proposal'),
            'detail' => data_get($notification->data, 'body'),
            'url' => $organizationId
                ? route('dashboard.officer-roster-workspace.show', $organizationId)
                : route('dashboard.admin-users', ['tab' => 'approvers']),
            'action' => $organizationId ? 'Open roster' : 'Appoint',
            'dismiss_url' => route('dashboard.notifications.read', $notification->id),
        ];
    }

    /**
     * @return array{kind: string, label: string, title: string, event_url: ?string, detail: ?string, url: string, action: string}
     */
    private function taskItem(User $user, ProposalWorkflowTask $task, string $kind, string $label, string $action): array
    {
        $event = $task->workflowRun?->event;

        return [
            'kind' => $kind,
            'label' => $label,
            'title' => (string) $event?->title,
            'event_url' => $event ? $this->eventAccess->workspaceUrl($event, $user) : null,
            'detail' => $task->title,
            'url' => route('dashboard.workflow-tasks.show', $task),
            'action' => $action,
        ];
    }
}
