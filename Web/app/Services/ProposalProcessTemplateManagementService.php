<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProposalProcessTemplateManagementService
{
    public function __construct(
        private readonly ProposalWorkflowAssignmentResolver $assignments,
        private readonly VenueCustodianTemplateCutover $custodian,
    ) {}

    public function create(array $data, User $actor): ProposalProcessTemplateVersion
    {
        return DB::transaction(function () use ($data, $actor): ProposalProcessTemplateVersion {
            $template = ProposalProcessTemplate::create([
                'name' => $data['template_name'],
                'description' => $data['template_description'] ?? null,
                'status' => ProposalProcessTemplate::STATUS_ACTIVE,
                'created_by' => $actor->id,
            ]);

            $version = ProposalProcessTemplateVersion::create([
                'template_id' => $template->id,
                'version_number' => 1,
                'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                'summary' => $data['summary'] ?? null,
            ]);

            $this->replaceDraftDefinition($version, $data);
            $this->audit($actor, 'create-proposal-process-template', $version);

            return $version->fresh($this->relationships());
        });
    }

    public function updateDraft(ProposalProcessTemplateVersion $version, array $data, User $actor): ProposalProcessTemplateVersion
    {
        return DB::transaction(function () use ($version, $data, $actor): ProposalProcessTemplateVersion {
            ProposalProcessTemplate::query()->lockForUpdate()->findOrFail($version->template_id);
            $version = ProposalProcessTemplateVersion::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($version);

            $version->template()->update([
                'name' => $data['template_name'],
                'description' => $data['template_description'] ?? null,
            ]);

            $version->update([
                'summary' => $data['summary'] ?? null,
            ]);

            $this->replaceDraftDefinition($version, $data);
            $this->audit($actor, 'update-proposal-process-template-draft', $version);

            return $version->fresh($this->relationships());
        });
    }

    public function draftDeletionError(ProposalProcessTemplateVersion $version): ?string
    {
        if ($version->status !== ProposalProcessTemplateVersion::STATUS_DRAFT
            || $version->published_at !== null || $version->published_by !== null
            || $version->retired_at !== null || $version->retired_by !== null) {
            return 'Only versions that have never been published can be deleted.';
        }

        if (($version->workflow_runs_count ?? $version->workflowRuns()->count()) > 0) {
            return 'This draft version is bound to a workflow run and must be preserved.';
        }

        if ($version->applicabilityRules->contains('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)) {
            return 'Deactivate this draft version’s applicability rules before deleting it.';
        }

        return null;
    }

    public function deleteDraft(ProposalProcessTemplateVersion $version, User $actor): void
    {
        DB::transaction(function () use ($version, $actor): void {
            $template = ProposalProcessTemplate::query()->lockForUpdate()->findOrFail($version->template_id);
            $version = ProposalProcessTemplateVersion::query()->lockForUpdate()->findOrFail($version->id);

            if ($error = $this->draftDeletionError($version)) {
                throw ValidationException::withMessages(['version' => $error]);
            }

            $this->audit($actor, 'delete-proposal-process-template-draft-version', $version, [
                'template_name' => $template->name,
                'reason' => 'draft deleted',
            ]);

            // Steps, dependencies and inactive rules are owned by the version and cascade.
            $version->delete();

            if (! $template->versions()->exists()
                && ! AuditLog::whereIn('action', ['publish-proposal-process-template-version', 'retire-proposal-process-template-version'])
                    ->where('details->template_id', $template->id)->exists()) {
                $template->delete();
            }
        });
    }

    public function publish(ProposalProcessTemplateVersion $version, User $actor): ProposalProcessTemplateVersion
    {
        return DB::transaction(function () use ($version, $actor): ProposalProcessTemplateVersion {
            $this->lockTemplateRoutes();
            $version = ProposalProcessTemplateVersion::query()
                ->whereKey($version->id)
                ->with(['steps.dependencies', 'applicabilityRules'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($version);

            if ($version->steps->isEmpty()) {
                throw ValidationException::withMessages([
                    'steps' => 'Add at least one process step before publishing.',
                ]);
            }

            $this->validateForPublication($version);

            $version->update([
                'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);

            $supersededRules = ProposalTemplateApplicabilityRule::query()
                ->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)
                ->whereHas('templateVersion', fn ($query) => $query->where('template_id', $version->template_id)
                    ->whereKeyNot($version->id)
                    ->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED));

            $supersedesDefault = (clone $supersededRules)->activeOrganizerDefaults()->exists();
            $supersededRules->update(['status' => ProposalTemplateApplicabilityRule::STATUS_INACTIVE]);
            if (($supersedesDefault || $this->isOrganizerVersion($version)) && ! $this->hasActiveOrganizerDefault()) {
                throw ValidationException::withMessages([
                    'rules' => 'Publishing this version would leave no active default organizer route.',
                ]);
            }

            $this->audit($actor, 'publish-proposal-process-template-version', $version);

            return $version->fresh($this->relationships());
        });
    }

    public function retire(ProposalProcessTemplateVersion $version, User $actor): ProposalProcessTemplateVersion
    {
        return DB::transaction(function () use ($version, $actor): ProposalProcessTemplateVersion {
            $this->lockTemplateRoutes();
            $template = ProposalProcessTemplate::findOrFail($version->template_id);
            $version = ProposalProcessTemplateVersion::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($version->status !== ProposalProcessTemplateVersion::STATUS_PUBLISHED) {
                throw ValidationException::withMessages([
                    'version' => 'Only published approval route versions can be retired.',
                ]);
            }

            // Judged by rules rather than template name, because OSA can rename templates.
            if ($template->status === ProposalProcessTemplate::STATUS_ACTIVE
                && $version->applicabilityRules()->activeOrganizerDefaults()->exists()
                && ! $this->hasActiveOrganizerDefault($version->id)) {
                throw ValidationException::withMessages([
                    'version' => 'Publish a replacement default organizer version before retiring this version.',
                ]);
            }

            $version->update([
                'status' => ProposalProcessTemplateVersion::STATUS_RETIRED,
                'retired_at' => now(),
                'retired_by' => $actor->id,
            ]);

            $this->audit($actor, 'retire-proposal-process-template-version', $version);

            return $version->fresh($this->relationships());
        });
    }

    public function createDraftFrom(ProposalProcessTemplateVersion $source, User $actor): ProposalProcessTemplateVersion
    {
        return DB::transaction(function () use ($source, $actor): ProposalProcessTemplateVersion {
            ProposalProcessTemplate::query()->lockForUpdate()->findOrFail($source->template_id);
            $source = ProposalProcessTemplateVersion::query()
                ->whereKey($source->id)
                ->with(['template', 'steps.prerequisiteSteps', 'applicabilityRules'])
                ->lockForUpdate()
                ->firstOrFail();

            $nextVersionNumber = ((int) $source->template->versions()->max('version_number')) + 1;

            $draft = ProposalProcessTemplateVersion::create([
                'template_id' => $source->template_id,
                'version_number' => $nextVersionNumber,
                'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                'summary' => 'Draft revision from version '.$source->version_number,
            ]);

            $stepMap = [];
            foreach ($source->steps as $step) {
                $copy = ProposalProcessStep::create([
                    'template_version_id' => $draft->id,
                    'step_key' => $step->step_key,
                    'title' => $step->title,
                    'description' => $step->description,
                    'step_type' => $step->step_type,
                    'phase' => $step->phase,
                    'display_order' => $step->display_order,
                    'is_required' => $step->is_required,
                    'is_gate' => $step->is_gate,
                    'condition_config' => $step->condition_config,
                ]);

                $stepMap[$step->id] = $copy->id;
            }

            foreach ($source->steps as $step) {
                foreach ($step->prerequisiteSteps as $prerequisite) {
                    ProposalProcessStepDependency::create([
                        'step_id' => $stepMap[$step->id],
                        'prerequisite_step_id' => $stepMap[$prerequisite->id],
                    ]);
                }
            }

            foreach ($source->applicabilityRules as $rule) {
                ProposalTemplateApplicabilityRule::create([
                    'template_version_id' => $draft->id,
                    'priority' => $rule->priority,
                    'organizer_role' => $rule->organizer_role,
                    'organization_type' => $rule->organization_type,
                    'college_id' => $rule->college_id,
                    'event_domain' => $rule->event_domain,
                    'activity_category' => $rule->activity_category,
                    'location_type' => $rule->location_type,
                    'is_default' => $rule->is_default,
                    'status' => $rule->status,
                    'effective_start' => $rule->effective_start,
                    'effective_end' => $rule->effective_end,
                ]);
            }

            $this->audit($actor, 'create-proposal-process-template-draft-version', $draft, [
                'source_version_id' => $source->id,
            ]);

            return $draft->fresh($this->relationships());
        });
    }

    private function replaceDraftDefinition(ProposalProcessTemplateVersion $version, array $data): void
    {
        $this->assertDraft($version);

        $existingSteps = $version->steps()->get(['id', 'step_key', 'condition_config']);
        $stepsById = $existingSteps->keyBy('id');
        $stepsByKey = $existingSteps->keyBy('step_key');

        $version->steps()->each(function (ProposalProcessStep $step): void {
            $step->dependencies()->delete();
        });
        $version->steps()->delete();
        $version->applicabilityRules()->delete();

        $stepByKey = [];
        foreach ($data['steps'] as $stepData) {
            $existingStep = $stepsById->get($stepData['id'] ?? '') ?? $stepsByKey->get($stepData['step_key']);
            $config = $existingStep?->condition_config ?? [];
            foreach (['assigned_role', 'assigned_scope', 'organization_types'] as $field) {
                if (! array_key_exists($field, $stepData)) {
                    continue;
                }

                $value = $stepData[$field];
                if (blank($value)) {
                    unset($config[$field]);
                } else {
                    $config[$field] = is_array($value) ? array_values(array_unique($value)) : $value;
                }
            }

            $step = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => $stepData['step_key'],
                'title' => $stepData['title'],
                'description' => $stepData['description'] ?? null,
                'step_type' => $stepData['step_type'],
                'phase' => $stepData['phase'] ?? null,
                'display_order' => (int) $stepData['display_order'],
                'is_required' => (bool) ($stepData['is_required'] ?? false),
                'is_gate' => (bool) ($stepData['is_gate'] ?? false),
                'condition_config' => $config === [] ? null : $config,
            ]);

            $stepByKey[$step->step_key] = $step;
        }

        foreach ($data['steps'] as $stepData) {
            $step = $stepByKey[$stepData['step_key']];

            foreach (($stepData['prerequisites'] ?? []) as $prerequisiteKey) {
                ProposalProcessStepDependency::create([
                    'step_id' => $step->id,
                    'prerequisite_step_id' => $stepByKey[$prerequisiteKey]->id,
                ]);
            }
        }

        foreach (($data['rules'] ?? []) as $ruleData) {
            ProposalTemplateApplicabilityRule::create([
                'template_version_id' => $version->id,
                'priority' => (int) $ruleData['priority'],
                'organizer_role' => $ruleData['organizer_role'] ?? null,
                'organization_type' => $ruleData['organization_type'] ?? null,
                'college_id' => $ruleData['college_id'] ?? null,
                'event_domain' => $ruleData['event_domain'] ?? null,
                'activity_category' => $ruleData['activity_category'] ?? null,
                'location_type' => $ruleData['location_type'] ?? null,
                'is_default' => (bool) ($ruleData['is_default'] ?? false),
                'status' => $ruleData['status'],
                'effective_start' => $ruleData['effective_start'] ?? null,
                'effective_end' => $ruleData['effective_end'] ?? null,
            ]);
        }
    }

    public function previewRoute(ProposalProcessTemplateVersion $version, string $organizationType): array
    {
        $usesEndorsementPolicy = $this->isOrganizerVersion($version)
            || $version->applicabilityRules->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)->contains('organizer_role', 'participant');

        return $version->steps->map(fn (ProposalProcessStep $step): array => [
            'title' => $step->title,
            'step_key' => $step->step_key,
            'not_required' => $this->assignments->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')) === 'organization_head'
                && $usesEndorsementPolicy
                ? ! ProposalProcessStep::requiresOrganizationEndorsement($organizationType)
                : $step->excludesOrganizationType($organizationType),
            'venue_gate' => $this->assignments->normalizeRoleKey($step->condition_config['assigned_role'] ?? null) === 'venue_custodian',
        ])->values()->all();
    }

    private function validateForPublication(ProposalProcessTemplateVersion $version): void
    {
        $activeRules = $version->applicabilityRules->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE);
        $participant = $activeRules->contains('organizer_role', 'participant');
        if (! $participant && ! $this->isOrganizerVersion($version)) {
            return;
        }

        $errors = [];
        if ($participant && $activeRules->contains(fn ($rule) => $rule->organizer_role !== 'participant')) {
            $errors['rules'] = 'Use separate template versions for participant and organizer routes.';
        }
        foreach ($version->steps->values() as $index => $step) {
            $config = $step->condition_config ?? [];
            $role = $this->assignments->normalizeRoleKey($config['assigned_role'] ?? null);
            if ($role === 'proponent' || ! isset(ProposalWorkflowAssignmentResolver::REVIEWER_ROLES[$role])) {
                $errors["steps.{$index}.assigned_role"] = 'Select a supported reviewer role.';
            }

            if ($participant && in_array($role, ['venue_custodian', 'chief_security'], true)) {
                $errors["steps.{$index}.assigned_role"] = 'Participant routes cannot include Venue Custodian or Chief Security.';
            }

            if ($role === 'organization_head' && ! $step->is_required) {
                $errors["steps.{$index}.is_required"] = 'The President endorsement must be required.';
            }

            if ($role === 'venue_custodian' && ! $step->is_gate) {
                $errors["steps.{$index}.is_gate"] = 'Mark the Venue Custodian step as a gate.';
            }

            if (array_key_exists('organization_types', $config)) {
                $types = $config['organization_types'];
                if ($role === 'organization_head') {
                    $errors["steps.{$index}.organization_types"] = 'President endorsement has fixed organization types.';
                } elseif (in_array($role, ['osa', 'venue_custodian'], true)) {
                    $errors["steps.{$index}.organization_types"] = 'OSA and Venue Custodian must apply to every organization type.';
                } elseif (! is_array($types) || ! array_is_list($types) || ! collect($types)->every(fn (mixed $type): bool => in_array($type, OrganizationManagementService::ORGANIZATION_TYPES, true))) {
                    $errors["steps.{$index}.organization_types"] = 'Select valid organization types.';
                }
            }
        }

        try {
            if ($participant) {
                $this->assertParticipantOsaGate($version);
            } else {
                $this->custodian->assertSafeGraph($version);
            }
            if (! app(OrganizerStepApplicabilityTemplateCutover::class)->hasEndorsementGraph($version->steps)) {
                throw new DomainException('Every review must follow one required President endorsement with no prerequisites or applicability overrides.');
            }
        } catch (DomainException $exception) {
            $errors['steps'] = $exception->getMessage();
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertParticipantOsaGate(ProposalProcessTemplateVersion $version): void
    {
        $this->custodian->assertOrderedDependencies($version);
        $osa = $version->steps->filter(fn ($step) => $this->assignments->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')) === 'osa');
        $gate = $osa->first();
        if ($osa->count() !== 1 || ! $gate->is_required || ! $gate->is_gate
            || $gate->display_order !== $version->steps->max('display_order')) {
            throw new DomainException('A participant template must end with one required OSA gate.');
        }

        $prerequisites = [$gate->id => true];
        foreach ($version->steps->sortByDesc('display_order') as $step) {
            if (isset($prerequisites[$step->id])) {
                foreach ($step->dependencies as $dependency) {
                    $prerequisites[$dependency->prerequisite_step_id] = true;
                }
            } elseif ($step->is_required) {
                throw new DomainException('The participant OSA gate must follow all required reviews.');
            }
        }
    }

    private function isOrganizerVersion(ProposalProcessTemplateVersion $version): bool
    {
        $activeRules = $version->applicabilityRules->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE);

        return $version->template->name === ProposalProcessTemplate::STANDARD_ORGANIZER_NAME
            || $activeRules->isEmpty()
            || $activeRules->contains(fn (ProposalTemplateApplicabilityRule $rule): bool => $rule->organizer_role !== 'participant'
                && $rule->event_domain !== 'hr');

    }

    private function lockTemplateRoutes(): void
    {
        ProposalProcessTemplate::query()->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function hasActiveOrganizerDefault(?string $exceptVersionId = null): bool
    {
        return ProposalProcessTemplateVersion::query()
            ->when($exceptVersionId, fn ($query) => $query->whereKeyNot($exceptVersionId))
            ->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED)
            ->whereHas('template', fn ($query) => $query->where('status', ProposalProcessTemplate::STATUS_ACTIVE))
            ->whereHas('applicabilityRules', fn ($rules) => $rules->activeOrganizerDefaults())
            ->exists();
    }

    private function assertDraft(ProposalProcessTemplateVersion $version): void
    {
        if ($version->status !== ProposalProcessTemplateVersion::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'version' => 'Create a new draft version before editing this published or retired template version.',
            ]);
        }
    }

    private function audit(
        User $actor,
        string $action,
        ProposalProcessTemplateVersion $version,
        array $extra = []
    ): void {
        AuditLog::create([
            'target_id' => $version->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => array_merge([
                'template_id' => $version->template_id,
                'version_number' => $version->version_number,
                'status' => $version->status,
            ], $extra),
        ]);
    }

    private function relationships(): array
    {
        return [
            'template',
            'steps.prerequisiteSteps',
            'applicabilityRules',
        ];
    }
}
