<?php

namespace Tests\Feature;

use App\Models\ProposalWorkflowTask;
use App\Models\User;
use Database\Seeders\DemoScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoScenarioLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_login_requires_local_app_environment_and_explicit_opt_in(): void
    {
        $email = DemoScenarioSeeder::LOGIN_EMAILS['Student'];
        User::factory()->create(['email' => $email]);

        config(['app.env' => 'production', 'services.eaes.dev_login_enabled' => true]);
        $this->get(route('dev.login.as', $email))->assertNotFound();

        config(['app.env' => 'local', 'services.eaes.dev_login_enabled' => false]);
        $this->get(route('dev.login.as', $email))->assertNotFound();
        $this->assertGuest();
    }

    public function test_enabled_demo_login_only_accepts_existing_allowlisted_accounts(): void
    {
        config(['app.env' => 'local', 'services.eaes.dev_login_enabled' => true]);
        $other = User::factory()->create();
        $email = DemoScenarioSeeder::LOGIN_EMAILS['Student'];

        $this->get(route('dev.login.as', $other->email))->assertNotFound();
        $this->get(route('dev.login.as', $email))->assertNotFound();
        $this->assertGuest();

        $demo = User::factory()->create(['email' => $email]);
        $this->get(route('dev.login.as', $email))->assertRedirectToRoute('account.no-workspace');
        $this->assertAuthenticatedAs($demo);
    }

    public function test_demo_scenarios_seed_a_secretary_proposal_waiting_for_the_president(): void
    {
        Storage::fake('local');
        $this->seed(DemoScenarioSeeder::class);

        config(['app.env' => 'local', 'services.eaes.dev_login_enabled' => true]);
        $this->get(route('dev.login.as', DemoScenarioSeeder::LOGIN_EMAILS['Super Admin (OSA)']))
            ->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard.admin-users'))->assertOk();

        $task = ProposalWorkflowTask::where('assigned_role', 'organization_head')
            ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->sole();
        $this->assertSame(DemoScenarioSeeder::LOGIN_EMAILS['Society Admin / President'], $task->assignedUser->email);
        $this->assertSame(
            DemoScenarioSeeder::LOGIN_EMAILS['Society Admin / Secretary and LSG Admin'],
            $task->workflowRun->startedBy->email,
        );
        $this->assertTrue($task->workflowRun->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->whereKeyNot($task->id)->doesntExist());
    }
}
