<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\Breadcrumbs;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreadcrumbNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_event_pages_return_admins_to_events_and_approvers_to_approvals(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Society Admin');
        $approver = User::factory()->create();
        $approver->assignRole('Faculty');

        $this->assertSame(['label' => 'Events', 'url' => route('dashboard.events')], Breadcrumbs::eventsParent($admin));
        $this->assertSame(
            ['label' => 'Events', 'url' => route('dashboard.events', ['workspace' => 'participating'])],
            Breadcrumbs::eventsParent($admin, ['workspace' => 'participating'])
        );
        $this->assertSame(['label' => 'Approvals', 'url' => route('dashboard.workflow-tasks.index')], Breadcrumbs::eventsParent($approver));
    }

    public function test_back_link_keeps_list_filters_but_drops_dialogs_and_other_views(): void
    {
        $filtered = route('dashboard.events').'?status=approved&q=ict&modal=attendance-rules&event=abc';
        request()->headers->set('referer', $filtered);
        $this->assertSame(route('dashboard.events').'?status=approved&q=ict', Breadcrumbs::back('dashboard.events'));

        // The Participant PPAs view is not the organizer list, so it is not reused there.
        request()->headers->set('referer', route('dashboard.events', ['workspace' => 'participating', 'q' => 'x']));
        $this->assertSame(route('dashboard.events').'?status=approved&q=ict', Breadcrumbs::back('dashboard.events'));
        $this->assertSame(
            route('dashboard.events', ['workspace' => 'participating', 'q' => 'x']),
            Breadcrumbs::back('dashboard.events', ['workspace' => 'participating'])
        );

        // Another site never becomes the back link.
        session()->flush();
        request()->headers->set('referer', 'https://example.com/dashboard/events?q=x');
        $this->assertSame(route('dashboard.events'), Breadcrumbs::back('dashboard.events'));
    }

    public function test_notifications_breadcrumb_shows_only_where_notifications_is_not_a_nav_item(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin (OSA)');
        $approver = User::factory()->create();
        $approver->assignRole('Faculty');

        $this->actingAs($admin)->get(route('dashboard.notifications'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('href="'.route('dashboard').'"', false);

        $this->actingAs($approver)->get(route('dashboard.notifications'))
            ->assertOk()
            ->assertDontSee('aria-label="Breadcrumb"', false);
    }
}
