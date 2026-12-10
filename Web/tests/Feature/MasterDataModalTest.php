<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_departments_share_one_edit_dialog_and_a_failed_edit_reopens_it_with_its_input(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $osa = User::factory()->create()->assignRole('Super Admin (OSA)');
        $college = College::factory()->create();
        $otherCollege = College::factory()->create();
        $departments = Department::factory()->count(3)->sequence(
            ['college_id' => $college->id],
            ['college_id' => $college->id],
            ['college_id' => $otherCollege->id],
        )->create();
        $department = $departments[1];
        $workspace = route('dashboard.departments.workspace.index');
        $updateUrl = route('dashboard.departments.workspace.update', $department);
        $formId = 'master-data-'.$department->id;
        $editDialog = '//dialog[starts-with(@id, "master-data-") and @id!="master-data-create"]';
        $document = new DOMDocument;

        $response = $this->actingAs($osa)->get($workspace)->assertOk();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame(1.0, $xpath->evaluate("count($editDialog)"));
        $this->assertSame(0.0, $xpath->evaluate("count({$editDialog}[@data-modal-open-on-load])"));
        $this->assertSame(1.0, $xpath->evaluate('count(//dialog[@id="master-data-create"])'));
        $triggers = $xpath->query('//button[@data-record]');
        $this->assertCount(3, $triggers);
        foreach ($triggers as $trigger) {
            $recordData = json_decode($trigger->getAttribute('data-record'), true, flags: JSON_THROW_ON_ERROR);
            $record = $departments->firstWhere('name', $recordData['subject']);
            $this->assertNotNull($record);
            $this->assertSame(route('dashboard.departments.workspace.update', $record), $recordData['action']);
        }

        $invalidCode = str_repeat('A', 21);
        $this->from($workspace)->put($updateUrl, [
            'form_id' => $formId,
            'name' => 'Revised department',
            'code' => $invalidCode,
            'college_id' => $otherCollege->id,
            'status' => 'inactive',
        ])->assertRedirect($workspace)->assertSessionHasErrors('code')->assertSessionHasInput('form_id', $formId);

        $response = $this->get($workspace)->assertOk();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $edit = $xpath->query('//dialog[@id="master-data-edit" and @data-modal-open-on-load]')->item(0);

        $this->assertNotNull($edit);
        $this->assertSame($updateUrl, $xpath->evaluate('string(.//form/@action)', $edit));
        $this->assertSame($formId, $xpath->evaluate('string(.//input[@name="form_id"]/@value)', $edit));
        $this->assertSame($department->name, $xpath->evaluate('string(.//*[@id="master-data-edit-subtitle"])', $edit));
        $this->assertSame('Revised department', $xpath->evaluate('string(.//input[@name="name"]/@value)', $edit));
        $this->assertSame($invalidCode, $xpath->evaluate('string(.//input[@name="code"]/@value)', $edit));
        $this->assertSame($otherCollege->id, $xpath->evaluate('string(.//select[@name="college_id" and @data-searchable]/option[@selected]/@value)', $edit));
        $this->assertSame('inactive', $xpath->evaluate('string(.//select[@name="status"]/option[@selected]/@value)', $edit));
        $this->assertSame(1.0, $xpath->evaluate('count(.//*[@data-error-summary]//*[@data-error-field="code"])', $edit));
    }
}
