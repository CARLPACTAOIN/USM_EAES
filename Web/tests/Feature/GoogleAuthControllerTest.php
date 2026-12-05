<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Database\Seeders\DemoScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GoogleAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_google_redirect_prompts_account_selection_with_institutional_domain_hint(): void
    {
        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
            'services.eaes.allowed_email_domain' => 'usm.edu.ph',
        ]);

        $response = $this->get(route('auth.google'));

        $response->assertRedirect();

        $location = $response->headers->get('Location');
        $this->assertIsString($location);
        $this->assertStringContainsString('accounts.google.com', $location);

        parse_str(parse_url($location, PHP_URL_QUERY) ?: '', $query);

        $this->assertSame('select_account', $query['prompt'] ?? null);
        $this->assertSame('usm.edu.ph', $query['hd'] ?? null);
    }

    #[DataProvider('homeRoutes')]
    public function test_google_callback_and_root_use_the_same_home_route(array $roles, string $destination): void
    {
        $email = in_array('Student', $roles, true) ? 's.account@usm.edu.ph' : 'account@usm.edu.ph';
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($roles);
        $this->mockGoogleUser($email);

        $this->get(route('auth.google.callback'))->assertRedirectToRoute($destination);
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirectToRoute($destination);
    }

    public static function homeRoutes(): array
    {
        $workflow = 'dashboard.workflow-tasks.index';

        return [
            'OSA' => [['Super Admin (OSA)'], 'dashboard'],
            'Society Admin' => [['Society Admin'], 'dashboard'],
            'Student' => [['Student'], 'portal'],
            'Student and Scanner' => [['Student', 'Scanner'], 'portal'],
            'Faculty' => [['Faculty'], $workflow],
            'Chief Security' => [['Chief Security'], $workflow],
            'Venue Custodian' => [['Venue Custodian'], $workflow],
            'Student and Society Admin' => [['Student', 'Society Admin'], 'dashboard'],
            'Venue Custodian and Society Admin' => [['Venue Custodian', 'Society Admin'], 'dashboard'],
            'No roles' => [[], 'account.no-workspace'],
        ];
    }

    public function test_google_callback_allows_new_pending_staff_to_open_workflow_tasks(): void
    {
        $email = 'pending.staff@usm.edu.ph';
        $this->mockGoogleUser($email);

        $this->get(route('auth.google.callback'))->assertRedirectToRoute('dashboard.workflow-tasks.index');
        $user = User::where('email', $email)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('faculty_or_staff_pending', $user->user_type);
        $this->assertTrue($user->hasRole('Faculty'));
        $this->get('/')->assertRedirectToRoute('dashboard.workflow-tasks.index');
        $this->get(route('dashboard.workflow-tasks.index'))->assertOk();
    }

    public function test_google_callback_routes_an_appointment_only_account_to_workflow_tasks(): void
    {
        $user = User::factory()->create(['email' => 'adviser@usm.edu.ph']);
        $user->assignRole('Faculty');
        $osa = User::factory()->create();
        $osa->assignRole('Super Admin (OSA)');
        $year = SchoolYear::factory()->active($osa)->create();
        $organization = Organization::create([
            'name' => 'Designated organization',
            'acronym' => 'DO',
            'type' => 'non_academic',
            'status' => 'active',
        ]);
        $assignments = app(AdminAssignmentService::class);
        $appointment = $assignments->appointInstitutional(
            $user, 'Organization Adviser', $year, $organization, $osa,
        );
        $user->removeRole('Faculty');
        $this->assertTrue($user->roles()->doesntExist());
        $this->mockGoogleUser($user->email);

        $this->get(route('auth.google.callback'))->assertRedirectToRoute('dashboard.workflow-tasks.index');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirectToRoute('dashboard.workflow-tasks.index');
        $this->get(route('dashboard.workflow-tasks.index'))->assertOk();

        $assignments->revokeInstitutional($appointment, $osa, 'Appointment ended.');

        $this->get('/')->assertRedirectToRoute('account.no-workspace');
        $this->get(route('dashboard.workflow-tasks.index'))->assertForbidden();
        $this->get(route('account.no-workspace'))->assertOk()->assertSee('No workspace assigned')->assertSee($user->email);
        $this->assertAuthenticatedAs($user);
    }

    public function test_demo_login_routes_faculty_to_the_same_home_as_root(): void
    {
        config(['app.env' => 'local', 'services.eaes.dev_login_enabled' => true]);
        $user = User::factory()->create(['email' => DemoScenarioSeeder::LOGIN_EMAILS['Faculty / Adviser']]);
        $user->assignRole('Faculty');

        $this->get(route('dev.login.as', $user->email))->assertRedirectToRoute('dashboard.workflow-tasks.index');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirectToRoute('dashboard.workflow-tasks.index');
    }

    public function test_google_callback_rejects_non_institutional_email_without_creating_session_or_user(): void
    {
        config(['services.eaes.allowed_email_domain' => 'usm.edu.ph']);

        $this->mockGoogleUser('personal@gmail.com');
        $this->actingAs(User::factory()->create())->withSession(['previous_session_data' => true]);

        $response = $this->get(route('auth.google.callback'));

        $response
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Access restricted to institutional @usm.edu.ph accounts.')
            ->assertSessionMissing('previous_session_data');

        $this->assertGuest();
        $this->assertDatabaseMissing(User::class, ['email' => 'personal@gmail.com']);
    }

    private function mockGoogleUser(string $email): void
    {
        $googleUser = (new SocialiteUser)->map(['id' => 'google-user-id', 'name' => 'Google User', 'email' => $email]);
        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
    }
}
