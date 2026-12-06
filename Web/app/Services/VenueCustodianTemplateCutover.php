<?php

namespace App\Services;

use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use DomainException;
use Illuminate\Support\Facades\DB;

class VenueCustodianTemplateCutover
{
    public function apply(): void
    {
        DB::transaction(function (): void {
            $rules = ProposalTemplateApplicabilityRule::query()
                ->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)
                ->where(fn ($q) => $q->whereNull('organizer_role')->orWhereIn('organizer_role', ['organizer', 'co_organizer']))
                ->where(fn ($q) => $q->whereNull('event_domain')->orWhere('event_domain', '!=', 'hr'))
                ->whereHas('templateVersion', fn ($q) => $q->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED)
                    ->whereHas('template', fn ($template) => $template->where('status', ProposalProcessTemplate::STATUS_ACTIVE)))
                ->with('templateVersion.steps.dependencies')
                ->lockForUpdate()->get();

            $groups = $rules->groupBy('template_version_id');
            $standard = ProposalProcessTemplate::query()->where('name', ProposalProcessTemplate::STANDARD_ORGANIZER_NAME)->where('status', ProposalProcessTemplate::STATUS_ACTIVE)->first()?->publishedVersion;
            if ($standard && ! $groups->has($standard->id)) {
                $groups->put($standard->id, collect());
            }

            foreach ($groups as $sourceId => $versionRules) {
                $source = $versionRules->first()?->templateVersion ?: $standard->load('steps.dependencies');
                if ($source->steps->contains(fn ($step) => $this->role($step) === 'venue_custodian')) {
                    $this->assertSafeGraph($source);

                    continue;
                }

                $osaSteps = $source->steps->filter(fn ($step) => $this->role($step) === 'osa');
                if ($osaSteps->isEmpty()) {
                    throw new DomainException("Template {$source->template_id} has no identifiable OSA step; correct it before the Custodian cutover.");
                }

                $next = ProposalProcessTemplateVersion::create([
                    'template_id' => $source->template_id,
                    'version_number' => ((int) $source->template->versions()->max('version_number')) + 1,
                    'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                    'summary' => 'Venue Custodian approval cutover from version '.$source->version_number,
                ]);
                $copies = [];
                $gateOrder = $osaSteps->min('display_order');
                foreach ($source->steps as $step) {
                    $copy = $step->replicate();
                    $copy->template_version_id = $next->id;
                    if ($copy->display_order >= $gateOrder) {
                        $copy->display_order++;
                    }
                    $copy->save();
                    $copies[$step->id] = $copy;
                }
                foreach ($source->steps as $step) {
                    foreach ($step->dependencies as $dependency) {
                        ProposalProcessStepDependency::create(['step_id' => $copies[$step->id]->id, 'prerequisite_step_id' => $copies[$dependency->prerequisite_step_id]->id]);
                    }
                }
                $legacyGates = $source->steps->filter(fn ($step) => $this->role($step) === 'venue_admin');
                if ($legacyGates->count() > 1) {
                    throw new DomainException('An organizer template has multiple legacy venue steps; correct it before cutover.');
                }
                $gateKey = 'venue_custodian_approval';
                $suffix = 2;
                while ($source->steps->contains('step_key', $gateKey)) {
                    $gateKey = 'venue_custodian_approval_'.$suffix++;
                }
                $gateAttributes = [
                    'template_version_id' => $next->id,
                    'step_key' => $gateKey,
                    'title' => 'Venue Custodian Approval',
                    'description' => 'Review use of the selected managed on-campus venue.',
                    'step_type' => ProposalProcessStep::TYPE_APPROVAL,
                    'phase' => 'venue',
                    'display_order' => $gateOrder,
                    'is_required' => true,
                    'is_gate' => true,
                    'condition_config' => ['assigned_role' => 'venue_custodian', 'assigned_scope' => 'venue', 'location_type' => 'on-campus'],
                ];
                if ($legacyGates->isNotEmpty()) {
                    $gate = $copies[$legacyGates->first()->id];
                    unset($gateAttributes['template_version_id'], $gateAttributes['step_key']);
                    $gate->update($gateAttributes);
                } else {
                    $gate = ProposalProcessStep::create($gateAttributes);
                }
                foreach ($source->steps->filter(fn ($step) => $this->role($step) === 'chief_security') as $security) {
                    ProposalProcessStepDependency::firstOrCreate(['step_id' => $gate->id, 'prerequisite_step_id' => $copies[$security->id]->id]);
                }
                foreach ($osaSteps as $osa) {
                    ProposalProcessStepDependency::firstOrCreate(['step_id' => $copies[$osa->id]->id, 'prerequisite_step_id' => $gate->id]);
                }
                $this->normalizeOrder($next);
                foreach ($versionRules as $rule) {
                    $copy = $rule->replicate();
                    $copy->template_version_id = $next->id;
                    $copy->unsetRelation('templateVersion');
                    $copy->save();
                }
                if ($versionRules->isEmpty() && ! $rules->contains('is_default', true)) {
                    ProposalTemplateApplicabilityRule::create([
                        'template_version_id' => $next->id,
                        'priority' => 0,
                        'is_default' => true,
                        'status' => ProposalTemplateApplicabilityRule::STATUS_ACTIVE,
                    ]);
                }
                $this->assertSafeGraph($next->fresh(['steps.dependencies']));
                $next->update(['status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED, 'published_at' => now()]);
                foreach ($versionRules as $rule) {
                    $rule->update(['status' => ProposalTemplateApplicabilityRule::STATUS_INACTIVE]);
                }
            }
        });
    }

    public function assertSafeGraph(ProposalProcessTemplateVersion $version): void
    {
        $version->loadMissing('steps.dependencies');
        $steps = $version->steps->keyBy('id');
        $gates = $steps->filter(fn ($step) => $this->role($step) === 'venue_custodian');
        $osa = $steps->filter(fn ($step) => $this->role($step) === 'osa');
        if ($gates->count() !== 1 || ! $gates->first()->is_required || ! $osa->contains(fn ($step) => $step->is_required && $step->is_gate)) {
            throw new DomainException('An organizer template must have one required Custodian gate and an OSA step.');
        }
        $gate = $gates->first();
        foreach ($osa as $step) {
            if (! $step->dependencies->contains('prerequisite_step_id', $gate->id)) {
                throw new DomainException('Every OSA step must depend on the Custodian gate.');
            }
        }
        foreach ($steps->filter(fn ($step) => $this->role($step) === 'chief_security') as $security) {
            if (! $gate->dependencies->contains('prerequisite_step_id', $security->id)) {
                throw new DomainException('The Custodian gate must depend on Chief Security.');
            }
        }

        $this->assertOrderedDependencies($version);
    }

    public function assertOrderedDependencies(ProposalProcessTemplateVersion $version): void
    {
        $version->loadMissing('steps.dependencies');
        $steps = $version->steps->keyBy('id');
        $visiting = [];
        $visited = [];
        $visit = function (string $id) use (&$visit, &$visiting, &$visited, $steps): void {
            if (isset($visiting[$id])) {
                throw new DomainException('The template would create a workflow dependency cycle.');
            }
            if (isset($visited[$id])) {
                return;
            }
            $visiting[$id] = true;
            foreach ($steps[$id]->dependencies as $dependency) {
                if (! $steps->has($dependency->prerequisite_step_id)) {
                    throw new DomainException('Workflow dependencies must remain within the template version.');
                }
                if ($steps[$dependency->prerequisite_step_id]->display_order >= $steps[$id]->display_order) {
                    throw new DomainException('Workflow prerequisites must precede their dependent steps.');
                }
                $visit($dependency->prerequisite_step_id);
            }
            unset($visiting[$id]);
            $visited[$id] = true;
        };
        foreach ($steps as $step) {
            $visit($step->id);
        }
    }

    private function role(ProposalProcessStep $step): ?string
    {
        return app(ProposalWorkflowAssignmentResolver::class)->normalizeRoleKey(data_get($step->condition_config, 'assigned_role'));
    }

    private function normalizeOrder(ProposalProcessTemplateVersion $version): void
    {
        $remaining = $version->steps()->with('dependencies')->get()->keyBy('id');
        $done = [];
        $order = 1;
        while ($remaining->isNotEmpty()) {
            $ready = $remaining->first(fn ($step) => $step->dependencies->every(fn ($dependency) => isset($done[$dependency->prerequisite_step_id])));
            if (! $ready) {
                throw new DomainException('The template would create a workflow dependency cycle.');
            }
            $ready->update(['display_order' => $order++]);
            $done[$ready->id] = true;
            $remaining->forget($ready->id);
        }
    }
}
