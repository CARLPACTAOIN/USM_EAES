<?php

namespace App\Livewire\Dashboard;

use App\Services\EventNotificationService;
use App\Services\SidebarBadgeService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class NotificationSidebarBadge extends Component
{
    #[Locked]
    public string $type = 'unread';

    public function mount(string $type = 'unread'): void
    {
        $this->type = in_array($type, SidebarBadgeService::TYPES, true) ? $type : 'unread';
    }

    #[On('notifications-updated')]
    #[On('pending-qr-link-resolved')]
    #[On('pending-qr-link-flagged')]
    public function refreshBadge(): void
    {
        // Listener method intentionally empty; Livewire re-renders the badge.
    }

    public function render()
    {
        $user = auth()->user();

        return view('livewire.dashboard.notification-sidebar-badge', [
            'count' => match (true) {
                ! $user => 0,
                $this->type === 'unread' => app(EventNotificationService::class)->summaryForUser($user)['unread_count'],
                default => app(SidebarBadgeService::class)->countFor($user, $this->type),
            },
        ]);
    }
}
