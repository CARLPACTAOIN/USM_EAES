<?php

namespace App\Services;

use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use Illuminate\Support\Facades\DB;

class OrganizerStepApplicabilityTemplateCutover
{
    public const DEFAULT_TYPES = [
        'adviser' => ['society', 'lsg', 'usg', 'non_academic_org'],
        'dept_chair' => ['society', 'academic_unit'],
        'college_dean' => ['society', 'lsg', 'academic_unit'],
    ];

    public function __construct(
        private readonly ProposalWorkflowAssignmentResolver $assignments,
        private readonly VenueCustodianTemplateCutover $custodian,
    ) {}

    public function apply(): void
    {
        DB::transaction(function (): void {
            $template = ProposalProcessTemplate::query()
                ->where('name', ProposalProcessTemplate::STANDARD_ORGANIZER_NAME)
                ->where('status', ProposalProcessTemplate::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            $source = $template?->publishedVersion()->with(['steps.dependencies', 'applicabilityRules'])->lockForUpdate()->first();
            if (! $source || $source->steps->every(fn (ProposalProcessStep $step): bool => $step->condition_config === $this->successorConditions($step))) {
                return;
            }

            $next = $template->versions()->create([
                'version_number' => ((int) $template->versions()->max('version_number')) + 1,
                'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                'summary' => 'Organizer step applicability cutover from version '.$source->version_number,
            ]);

            $stepIds = [];
            foreach ($source->steps as $step) {
                $copy = $step->replicate()->withoutRelations();
                $copy->template_version_id = $next->id;
                $copy->condition_config = $this->successorConditions($step);
                $copy->save();
                $stepIds[$step->id] = $copy->id;
            }

            foreach ($source->steps as $step) {
                foreach ($step->dependencies as $dependency) {
                    ProposalProcessStepDependency::create([
                        'step_id' => $stepIds[$step->id],
                        'prerequisite_step_id' => $stepIds[$dependency->prerequisite_step_id],
                    ]);
                }
            }

            foreach ($source->applicabilityRules as $rule) {
                $copy = $rule->replicate()->withoutRelations();
                $copy->template_version_id = $next->id;
                $copy->save();
            }

            $this->custodian->assertSafeGraph($next);
            $next->update(['status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED, 'published_at' => now()]);

            foreach ($source->applicabilityRules->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE) as $rule) {
                $rule->update(['status' => ProposalTemplateApplicabilityRule::STATUS_INACTIVE]);
            }
        });
    }

    private function successorConditions(ProposalProcessStep $step): ?array
    {
        $config = $step->condition_config;
        $role = $this->assignments->normalizeRoleKey($config['assigned_role'] ?? null);
        if (isset(self::DEFAULT_TYPES[$role])) {
            $config['organization_types'] = self::DEFAULT_TYPES[$role];
        }

        return $config;
    }
}
