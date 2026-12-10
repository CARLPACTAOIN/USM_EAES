<?php

namespace Tests\Feature;

use App\Models\SchoolYear;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolYearModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_years_share_dialogs_and_a_failed_edit_reopens_with_its_input(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $osa = User::factory()->create();
        $osa->assignRole('Super Admin (OSA)');
        $first = SchoolYear::factory()->create([
            'label' => '2025-2026',
            'starts_on' => '2025-07-01',
            'ends_on' => '2026-06-30',
        ]);
        $second = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
        ]);
        $workspace = route('dashboard.school-years.workspace.index');
        $response = $this->actingAs($osa)->get($workspace)->assertOk();

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        $this->assertSame(1.0, $xpath->evaluate('count(//dialog[starts-with(@id, "edit-") and @data-modal])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//dialog[starts-with(@id, "activate-") and @data-modal])'));
        $response->assertSee(route('dashboard.school-years.workspace.update', $first))
            ->assertSee(route('dashboard.school-years.workspace.update', $second));

        $formId = 'edit-'.$second->id;
        $updateUrl = route('dashboard.school-years.workspace.update', $second);
        $this->from($workspace)->put($updateUrl, [
            'school_year_form' => $formId,
            'label' => 'Invalid label',
            'starts_on' => '2026-07-10',
            'ends_on' => '2027-06-15',
        ])->assertRedirect($workspace)->assertSessionHasErrors('label')->assertSessionHasInput('school_year_form', $formId);

        $response = $this->get($workspace)->assertOk();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $edit = $xpath->query('//dialog[@id="edit-school-year" and @data-modal-open-on-load]')->item(0);

        $this->assertNotNull($edit);
        $this->assertSame($updateUrl, $xpath->evaluate('string(.//form/@action)', $edit));
        $this->assertSame($formId, $xpath->evaluate('string(.//input[@name="school_year_form"]/@value)', $edit));
        $this->assertSame('Invalid label', $xpath->evaluate('string(.//input[@name="label"]/@value)', $edit));
        $this->assertSame('2026-07-10', $xpath->evaluate('string(.//input[@name="starts_on"]/@value)', $edit));
        $this->assertSame('2027-06-15', $xpath->evaluate('string(.//input[@name="ends_on"]/@value)', $edit));
        $this->assertSame(1.0, $xpath->evaluate('count(.//*[@data-error-summary]//*[@data-error-field="label"])', $edit));
    }
}
