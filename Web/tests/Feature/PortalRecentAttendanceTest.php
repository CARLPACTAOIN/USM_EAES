<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalRecentAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_late_cutoff_attendance_uses_the_student_late_badge(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $student = User::factory()->create();
        $student->assignRole('Student');
        $organization = Organization::create(['name' => 'Test Organization', 'acronym' => 'TEST', 'type' => 'non_academic_org']);
        $event = Event::factory()->create(['organization_id' => $organization->id, 'title' => 'Cutoff Assembly']);
        $day = $event->eventDays()->create([
            'day_number' => 1,
            'date' => $event->start_date,
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);
        AttendanceRecord::create([
            'event_id' => $event->id,
            'event_day_id' => $day->id,
            'student_id' => $student->id,
            'time_in' => now(),
            'society_status' => 'late_cutoff',
            'competition_status' => 'late_cutoff',
            'completion_status' => 'complete',
        ]);

        $this->actingAs($student)->get(route('portal'))->assertOk()
            ->assertSeeInOrder(['Cutoff Assembly', '<span class="badge badge-pending">Late</span>'], false)
            ->assertDontSee('Late cutoff');
    }
}
