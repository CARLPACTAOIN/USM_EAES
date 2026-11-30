<?php

namespace App\Services;

use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use DomainException;
use Illuminate\Support\Collection;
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
            ProposalProcessTemplate::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $rules = ProposalTemplateApplicabilityRule::query()
                ->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)
                ->where(fn ($query) => $query->whereNull('organizer_role')->orWhereIn('organizer_role', ['organizer', 'co_organizer']))
                ->where(fn ($query) => $query->whereNull('event_domain')->orWhere('event_domain', '!=', 'hr'))
                ->whereHas('templateVersion', fn ($query) => $query->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED)
                    ->whereHas('template', fn ($template) => $template->where('status', ProposalProcessTemplate::STATUS_ACTIVE)))
                ->with('templateVersion.steps.dependencies')
                ->lockForUpdate()
                ->get();

            foreach ($rules->groupBy('template_version_id') as $versionRules) {
                $source = $versionRules->first()->templateVersion;
                $template = $source->template;
                $standard = $template->name === ProposalProcessTemplate::STANDARD_ORGANIZER_NAME;

                if ($this->hasEndorsementGraph($source->steps)
                    && (! $standard || $source->steps->every(fn ($step) => $step->condition_config === $this->successorConditions($step, true)))) {
                    continue;
                }

                $this->publishSuccessor($source, $versionRules, $standard);
            }
        });
    }

    /** @param Collection<int, ProposalProcessStep> $steps */
    public function hasEndorsementGraph(Collection $steps): bool
    {
        $heads = $steps->filter(fn ($step) => $this->role($step) === 'organization_head');
        $head = $heads->first();

        // With the separately validated acyclic graph, one root makes every step depend on it.
        return $heads->count() === 1
            && $head->is_required
            && $head->dependencies->isEmpty()
            && ! array_key_exists('organization_types', $head->condition_config ?? [])
            && ! data_get($head->condition_config, 'allow_not_required')
            && ! data_get($head->condition_config, 'allow_unassigned_required')
            && $steps->every(fn ($step) => $this->role($step) !== 'proponent'
                && ($step->is($head) || $step->dependencies->isNotEmpty()));
    }

    public static function headAttributes(): array
    {
        return [
            'step_key' => 'organization_head_endorsement',
            'title' => 'President Endorsement',
            'description' => 'Endorsement by the verified organization President.',
            'step_type' => ProposalProcessStep::TYPE_ENDORSEMENT,
            'phase' => 'endorsement',
            'display_order' => 1,
            'is_required' => true,
            'condition_config' => ['assigned_role' => 'organization_head', 'assigned_scope' => 'organization'],
        ];
    }

    private function publishSuccessor(ProposalProcessTemplateVersion $source, Collection $rules, bool $standard): void
    {
        $next = $source->template->versions()->create([
            'version_number' => ((int) $source->template->versions()->max('version_number')) + 1,
            'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
            'summary' => 'Organization endorsement and step applicability cutover from version '.$source->version_number,
        ]);

        $steps = $source->steps->keyBy('id');
        $head = $steps->first(fn ($step) => $this->role($step) === 'organization_head');
        $headAttributes = $head ? $head->getAttributes() : self::headAttributes();
        if (! $head) {
            $baseKey = $headAttributes['step_key'];
            for ($suffix = 2; $steps->contains('step_key', $headAttributes['step_key']); $suffix++) {
                $headAttributes['step_key'] = $baseKey.'_'.$suffix;
            }
        }
        $headAttributes['condition_config'] = $head ? $this->successorConditions($head, $standard) : self::headAttributes()['condition_config'];
        $headCopy = $next->steps()->create(array_replace($headAttributes, ['display_order' => 1, 'is_required' => true]));

        $copies = [];
        $order = 2;
        foreach ($source->steps as $step) {
            if (in_array($this->role($step), ['proponent', 'organization_head'], true)) {
                continue;
            }

            $copy = $step->replicate()->withoutRelations();
            $copy->template_version_id = $next->id;
            $copy->condition_config = $this->successorConditions($step, $standard);
            $copy->display_order = $order++;
            $copy->save();
            $copies[$step->id] = $copy;
        }

        $resolvePrerequisites = function (ProposalProcessStep $step, array $visited = []) use (&$resolvePrerequisites, $steps, $copies, $headCopy): array {
            if (isset($visited[$step->id])) {
                throw new DomainException('The organization endorsement cutover found a dependency cycle.');
            }
            $visited[$step->id] = true;
            $ids = [];
            foreach ($step->dependencies as $dependency) {
                $prerequisite = $steps->get($dependency->prerequisite_step_id);
                if (! $prerequisite) {
                    throw new DomainException('Workflow dependencies must remain within the template version.');
                }
                $ids = array_merge($ids, match ($this->role($prerequisite)) {
                    // The President moves first, so dependents keep what came before that step.
                    'organization_head' => [$headCopy->id, ...$resolvePrerequisites($prerequisite, $visited)],
                    'proponent' => $resolvePrerequisites($prerequisite, $visited),
                    default => [$copies[$prerequisite->id]->id],
                });
            }

            return $ids;
        };

        foreach ($copies as $sourceId => $copy) {
            foreach (array_unique($resolvePrerequisites($steps[$sourceId]) ?: [$headCopy->id]) as $prerequisiteId) {
                ProposalProcessStepDependency::create(['step_id' => $copy->id, 'prerequisite_step_id' => $prerequisiteId]);
            }
        }

        $this->custodian->assertSafeGraph($next);
        foreach ($rules as $rule) {
            $copy = $rule->replicate()->withoutRelations();
            $copy->template_version_id = $next->id;
            $copy->save();
            $rule->update(['status' => ProposalTemplateApplicabilityRule::STATUS_INACTIVE]);
        }

        $next->update(['status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED, 'published_at' => now()]);
    }

    private function successorConditions(ProposalProcessStep $step, bool $standard): ?array
    {
        $config = $step->condition_config;
        $role = $this->role($step);
        if ($role === 'organization_head') {
            unset($config['organization_types'], $config['allow_not_required'], $config['allow_unassigned_required']);
        } elseif ($standard && isset(self::DEFAULT_TYPES[$role])) {
            $config['organization_types'] = self::DEFAULT_TYPES[$role];
        }

        return $config;
    }

    private function role(ProposalProcessStep $step): ?string
    {
        return $this->assignments->normalizeRoleKey(data_get($step->condition_config, 'assigned_role'));
    }
}
