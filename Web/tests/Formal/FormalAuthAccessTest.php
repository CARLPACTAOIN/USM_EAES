<?php

namespace Tests\Formal;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\SchoolYear;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use PHPUnit\Framework\Attributes\Group;

class FormalAuthAccessTest extends FormalTestCase
{
    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-01')]
    public function test_ft_01_callback_routes_officer_to_owned_scope_selection(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 25)->setTime(9, 0));
        $college = College::factory()->create();
        $year = SchoolYear::factory()->create([
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $first = Organization::factory()->for($college)->create(['type' => 'society', 'status' => 'active']);
        $second = Organization::factory()->for($college)->create(['type' => 'society', 'status' => 'active']);
        $officer = $this->student($first, ['email' => 's.formal.officer@usm.edu.ph']);
        $officer->assignRole('Society Admin');

        foreach ([$first, $second] as $organization) {
            $assignment = $officer->adminAssignments()->create([
                'role_name' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'school_year_id' => $year->id,
                'academic_year' => $year->label,
                'start_date' => $year->starts_on,
                'end_date' => $year->ends_on,
                'position_title' => 'President',
                'status' => AdminAssignment::STATUS_ACTIVE,
                'is_primary_admin' => true,
            ]);
        }

        $profile = (new GoogleUser)->map([
            'id' => 'formal-officer',
            'name' => $officer->name,
            'email' => $officer->email,
        ]);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($profile);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertRedirectToRoute('authority-context.index');
        $this->assertAuthenticatedAs($officer);
        $this->post(route('authority-context.store'), ['assignment_id' => $assignment->id])
            ->assertRedirectToRoute('dashboard')
            ->assertSessionHas('active_authority_assignment_id', $assignment->id);
        $this->get(route('dashboard'))->assertOk()->assertSee($second->name);
    }

    #[Group('ST-11')]
    #[Group('FT-04')]
    public function test_ft_04_web_logout_requires_new_sign_in_for_portal(): void
    {
        $student = $this->student(Organization::factory()->create());
        $this->actingAs($student)->withSession(['formal_session_marker' => true]);
        $this->get(route('portal'))->assertOk();

        $this->post(route('logout'))->assertRedirectToRoute('login')->assertSessionMissing('formal_session_marker');
        $this->assertGuest();
        $this->get(route('portal'))->assertRedirectToRoute('login');
        $this->get(route('login'))->assertOk()->assertSee(route('auth.google'));
    }

    #[Group('ST-11')]
    #[Group('FT-04')]
    public function test_ft_04_mobile_logout_revokes_presented_token_for_assignments(): void
    {
        $user = $this->student(Organization::factory()->create());
        $presented = $user->createToken('formal-mobile', ['scanner-assignments']);
        $other = $user->createToken('formal-other-device', ['scanner-assignments']);

        $this->withToken($presented->plainTextToken)->getJson('/api/v1/scanner/assignments')->assertOk();
        Auth::forgetGuards();
        $this->postJson('/api/v1/mobile/logout')->assertOk()->assertJsonPath('success', true);
        $this->assertModelMissing($presented->accessToken);
        $this->assertModelExists($other->accessToken);

        Auth::forgetGuards();
        $this->getJson('/api/v1/scanner/assignments')->assertUnauthorized();
    }

    /** Owner decision O-02 (2026-12-13): sign-out also ends scanner-activation access. */
    #[Group('FT-04')]
    public function test_ft_04_mobile_logout_also_revokes_scanner_activation_tokens(): void
    {
        $user = $this->student(Organization::factory()->create());
        $presented = $user->createToken('formal-mobile', ['scanner-assignments']);
        $otherDevice = $user->createToken('formal-other-device', ['scanner-assignments']);
        $scanner = $user->createToken('scanner-formal-event', ['scan-qr-codes', 'manual-entry-id']);

        $this->withToken($presented->plainTextToken)->postJson('/api/v1/mobile/logout')->assertOk();

        $this->assertModelMissing($presented->accessToken);
        $this->assertModelMissing($scanner->accessToken);
        $this->assertModelExists($otherDevice->accessToken);
        Auth::forgetGuards();
        $this->withToken($scanner->plainTextToken)->postJson('/api/v1/attendance/sync', [])->assertUnauthorized();
    }

    #[Group('FT-06')]
    public function test_ft_06_invalid_and_conflicting_qr_values_leave_ownership_unchanged(): void
    {
        $department = Department::factory()->create();
        $organization = Organization::factory()->for($department)->for($department->college)->create(['type' => 'society']);
        $owner = $this->student($organization, ['qr_code_value' => 'FORMAL-QR-OWNER']);
        $student = $this->student($organization, ['qr_code_value' => 'FORMAL-QR-STUDENT']);
        $data = [
            ...$student->only(['college_id', 'department_id', 'program_id', 'organization_id', 'year_level']),
            'student_id_number' => '23-00999',
        ];

        foreach (['FORMAL-QR-OWNER', str_repeat('x', 4096)] as $invalidQr) {
            $this->actingAs($student)->post(route('portal.profile.update'), [
                ...$data,
                'qr_code_value' => $invalidQr,
            ])->assertSessionHasErrors('qr_code_value');
            $this->assertSame('FORMAL-QR-OWNER', $owner->fresh()->qr_code_value);
            $this->assertSame('FORMAL-QR-STUDENT', $student->fresh()->qr_code_value);
        }
    }
}
