@php
    $formUid = $formId ?? ('wf_' . substr(md5(uniqid('', true)), 0, 8));

    $fixedApplicabilityRoles = \App\Services\ProposalWorkflowAssignmentResolver::FIXED_APPLICABILITY_ROLES;
    $savedRoutes = isset($previewVersion) ? collect($organizationTypes)->mapWithKeys(fn ($type) => [
        $type => $templateManagement->previewRoute($previewVersion, $type),
    ])->all() : [];

    $cleanSteps = collect($steps ?? [])->values()->map(function ($s, $idx) use ($assignments, $roleLabels) {
        $role = (string) ($s['assigned_role'] ?? '');
        $normalizedRole = $assignments->normalizeRoleKey($role);

        return [
            'id' => $s['id'] ?? null,
            'display_order' => (int) ($s['display_order'] ?? ($idx + 1)),
            'step_key' => (string) ($s['step_key'] ?? ''),
            'title' => (string) ($s['title'] ?? ''),
            'description' => (string) ($s['description'] ?? ''),
            'step_type' => (string) ($s['step_type'] ?? 'approval'),
            'phase' => (string) ($s['phase'] ?? ($s['step_type'] ?? 'approval')),
            'assigned_role' => isset($roleLabels[$normalizedRole]) ? $normalizedRole : $role,
            'organization_types' => array_values(array_filter((array) ($s['organization_types'] ?? []))),
            'assigned_scope' => (string) ($s['assigned_scope'] ?? 'organization'),
            'is_required' => (bool) ($s['is_required'] ?? true),
            'is_gate' => (bool) ($s['is_gate'] ?? false),
            'prerequisites' => array_values(array_filter((array) ($s['prerequisites'] ?? []))),
        ];
    })->all();

    $cleanRules = collect($rules ?? [])->values()->map(function ($r) {
        return [
            'priority' => (int) ($r['priority'] ?? 0),
            'organizer_role' => (string) ($r['organizer_role'] ?? ''),
            'organization_type' => (string) ($r['organization_type'] ?? ''),
            'college_id' => (string) ($r['college_id'] ?? ''),
            'event_domain' => (string) ($r['event_domain'] ?? ''),
            'activity_category' => (string) ($r['activity_category'] ?? ''),
            'location_type' => (string) ($r['location_type'] ?? ''),
            'status' => (string) ($r['status'] ?? 'active'),
            'effective_start' => (string) ($r['effective_start'] ?? ''),
            'effective_end' => (string) ($r['effective_end'] ?? ''),
            'is_default' => (bool) ($r['is_default'] ?? false),
        ];
    })->all();

    if (($useStarterRules ?? false) && empty($cleanRules)) {
        $cleanRules = [
            [
                'priority' => 10,
                'organizer_role' => '',
                'organization_type' => '',
                'college_id' => '',
                'event_domain' => 'student_affairs',
                'activity_category' => '',
                'location_type' => '',
                'status' => 'active',
                'effective_start' => '',
                'effective_end' => '',
                'is_default' => false,
            ],
            [
                'priority' => 0,
                'organizer_role' => '',
                'organization_type' => '',
                'college_id' => '',
                'event_domain' => '',
                'activity_category' => '',
                'location_type' => '',
                'status' => 'active',
                'effective_start' => '',
                'effective_end' => '',
                'is_default' => true,
            ],
        ];
    }

    $formErrors = ($showFormErrors ?? false) ? $errors->getMessages() : [];
    $firstError = array_key_first($formErrors) ?? '';
    $initialTab = match (str($firstError)->before('.')->toString()) {
        'steps' => 'steps',
        'rules' => 'rules',
        default => 'general',
    };
@endphp

@once
<script>
    if (typeof window.workflowBuilder !== 'function') {
        window.workflowBuilder = function(config) {
            return {
                activeTab: config.initialTab,
                tabs: ['general', 'steps', 'rules'],
                goTo(tab) {
                    this.activeTab = tab;
                    this.$refs.body.scrollTop = 0;
                },
                resetTab() {
                    if (this.$refs.body) this.goTo('general');
                },
                get tabIndex() {
                    return this.tabs.indexOf(this.activeTab);
                },
                previewType: config.organizationTypes[0],
                savedRoutes: config.savedRoutes,
                fieldErrors: config.fieldErrors,
                roleLabels: config.roleLabels,
                fixedApplicabilityRoles: config.fixedApplicabilityRoles,

                fieldError(index, field, section = 'steps') {
                    const key = section + '.' + index + '.' + field;
                    return Object.entries(this.fieldErrors)
                        .find(([name]) => name === key || name.startsWith(key + '.'))?.[1]?.[0] || '';
                },
                templateName: config.templateName || '',
                templateDescription: config.templateDescription || '',
                summary: config.summary || '',
                steps: config.steps.map(step => ({ organization_types: [], ...step })),
                rules: (config.rules && config.rules.length) ? JSON.parse(JSON.stringify(config.rules)) : [],

                get isParticipant() {
                    return this.rules.some(rule => rule.status === 'active' && rule.organizer_role === 'participant');
                },

                get isOrganizer() {
                    const activeRules = this.rules.filter(rule => rule.status === 'active');
                    return this.templateName.trim() === config.organizerTemplateName
                        || !activeRules.length
                        || activeRules.some(rule => rule.organizer_role !== 'participant' && rule.event_domain !== 'hr');
                },

                addStep() {
                    if (this.steps.length >= 20) return;
                    const nextOrder = this.steps.length + 1;
                    this.steps.push({
                        display_order: nextOrder,
                        step_key: '',
                        title: '',
                        description: '',
                        step_type: 'approval',
                        phase: 'approval',
                        assigned_role: '',
                        organization_types: [],
                        assigned_scope: 'organization',
                        is_required: true,
                        is_gate: false,
                        prerequisites: []
                    });
                },
                removeStep(index) {
                    const removedKey = this.steps[index].step_key;
                    this.steps.splice(index, 1);
                    this.syncOrdersAndPrereqs(removedKey);
                },
                moveUp(index) {
                    if (index <= 0) return;
                    const temp = this.steps[index];
                    this.steps.splice(index, 1);
                    this.steps.splice(index - 1, 0, temp);
                    this.syncOrdersAndPrereqs();
                },
                moveDown(index) {
                    if (index >= this.steps.length - 1) return;
                    const temp = this.steps[index];
                    this.steps.splice(index, 1);
                    this.steps.splice(index + 1, 0, temp);
                    this.syncOrdersAndPrereqs();
                },
                duplicateStep(index) {
                    if (this.steps.length >= 20) return;
                    const orig = this.steps[index];
                    const copy = JSON.parse(JSON.stringify(orig));
                    copy.display_order = this.steps.length + 1;
                    copy.step_key = orig.step_key ? `${orig.step_key}_copy` : '';
                    copy.title = orig.title ? `${orig.title} (Copy)` : '';
                    this.steps.push(copy);
                },
                syncOrdersAndPrereqs(removedKey = null) {
                    this.steps.forEach((step, idx) => {
                        step.display_order = idx + 1;
                        const earlierKeys = this.steps.slice(0, idx).map(s => s.step_key).filter(Boolean);
                        step.prerequisites = (step.prerequisites || []).filter(k => k !== removedKey && earlierKeys.includes(k));
                    });
                },
                autoSlug(index) {
                    if (!this.steps[index].step_key || this.steps[index].step_key.trim() === '') {
                        this.steps[index].step_key = (this.steps[index].title || '')
                            .toLowerCase()
                            .replace(/[^a-z0-9_-]+/g, '_')
                            .replace(/^_+|_+$/g, '');
                    }
                },
                isPresidentStep(step) {
                    return step.assigned_role === 'organization_head' && (this.isOrganizer || this.isParticipant);
                },
                getEarlierSteps(currentIndex) {
                    return this.steps.slice(0, currentIndex).filter(s => s.step_key && s.step_key.trim().length > 0);
                },
                togglePrereq(stepIndex, prereqKey) {
                    if (!this.steps[stepIndex].prerequisites) {
                        this.steps[stepIndex].prerequisites = [];
                    }
                    const i = this.steps[stepIndex].prerequisites.indexOf(prereqKey);
                    if (i > -1) {
                        this.steps[stepIndex].prerequisites.splice(i, 1);
                    } else {
                        this.steps[stepIndex].prerequisites.push(prereqKey);
                    }
                },
                hasPrereq(stepIndex, prereqKey) {
                    return Array.isArray(this.steps[stepIndex].prerequisites) && this.steps[stepIndex].prerequisites.includes(prereqKey);
                },
                addRule() {
                    if (this.rules.length >= 12) return;
                    this.rules.push({
                        priority: 5,
                        organizer_role: '',
                        organization_type: '',
                        college_id: '',
                        event_domain: '',
                        activity_category: '',
                        location_type: '',
                        status: 'active',
                        effective_start: '',
                        effective_end: '',
                        is_default: false
                    });
                },
                removeRule(index) {
                    if (this.rules.length <= 1) return;
                    this.rules.splice(index, 1);
                },
                applyPreset(type) {
                    if (type === 'standard') {
                        this.steps = [
                            { display_order: 1, step_key: 'adviser_endorsement', title: 'Adviser endorsement', description: 'Review and endorsement by the faculty adviser.', step_type: 'endorsement', phase: 'endorsement', assigned_role: 'adviser', assigned_scope: 'organization', is_required: true, is_gate: false, prerequisites: [] },
                            { display_order: 2, step_key: 'venue_custodian_approval', title: 'Venue Custodian approval', description: '', step_type: 'approval', phase: 'venue', assigned_role: 'venue_custodian', assigned_scope: 'venue', is_required: true, is_gate: true, prerequisites: ['adviser_endorsement'] },
                            { display_order: 3, step_key: 'osa_review', title: 'OSA review', description: 'Final review and institutional approval by OSA.', step_type: 'approval', phase: 'approval', assigned_role: 'osa', assigned_scope: 'university', is_required: true, is_gate: true, prerequisites: ['venue_custodian_approval'] }
                        ];
                    } else if (type === 'multi_tier') {
                        this.steps = [
                            { display_order: 1, step_key: 'adviser_endorsement', title: 'Adviser endorsement', description: 'Review and endorsement by the faculty adviser.', step_type: 'endorsement', phase: 'endorsement', assigned_role: 'adviser', assigned_scope: 'organization', is_required: true, is_gate: false, prerequisites: [] },
                            { display_order: 2, step_key: 'dept_chair_endorsement', title: 'Department Chair endorsement', description: 'Academic department head endorsement.', step_type: 'endorsement', phase: 'endorsement', assigned_role: 'dept_chair', assigned_scope: 'department', is_required: true, is_gate: false, prerequisites: ['adviser_endorsement'] },
                            { display_order: 3, step_key: 'dean_clearance', title: 'College Dean clearance', description: 'College dean academic and facility clearance.', step_type: 'clearance', phase: 'clearance', assigned_role: 'college_dean', assigned_scope: 'college', is_required: true, is_gate: false, prerequisites: ['dept_chair_endorsement'] },
                            { display_order: 4, step_key: 'security_clearance', title: 'Security clearance', description: 'Campus security office safety clearance.', step_type: 'clearance', phase: 'clearance', assigned_role: 'chief_security', assigned_scope: 'university', is_required: true, is_gate: false, prerequisites: ['dean_clearance'] },
                            { display_order: 5, step_key: 'venue_custodian_approval', title: 'Venue Custodian approval', description: '', step_type: 'approval', phase: 'venue', assigned_role: 'venue_custodian', assigned_scope: 'venue', is_required: true, is_gate: true, prerequisites: ['security_clearance'] },
                            { display_order: 6, step_key: 'osa_approval', title: 'OSA approval', description: 'Final institutional approval and digital permit generation.', step_type: 'approval', phase: 'approval', assigned_role: 'osa', assigned_scope: 'university', is_required: true, is_gate: true, prerequisites: ['venue_custodian_approval'] }
                        ];
                    }
                    this.steps.forEach(step => {
                        step.display_order++;
                        step.prerequisites = step.prerequisites.length ? step.prerequisites : ['organization_head_endorsement'];
                        step.organization_types = [...(config.defaultTypes[step.assigned_role] || [])];
                    });
                    this.steps.unshift({
                        display_order: 1, step_key: 'organization_head_endorsement', title: 'President endorsement',
                        description: '', step_type: 'endorsement', phase: 'endorsement', assigned_role: 'organization_head',
                        assigned_scope: 'organization', is_required: true, is_gate: false, prerequisites: [], organization_types: [],
                    });
                    this.syncOrdersAndPrereqs();
                }
            };
        };
    }
</script>
@endonce

<div data-workflow-builder x-data="workflowBuilder({
    initialTab: @js($initialTab),
    organizerTemplateName: @js(\App\Models\ProposalProcessTemplate::STANDARD_ORGANIZER_NAME),
    templateName: @js($templateName ?? ''),
    templateDescription: @js($templateDescription ?? ''),
    summary: @js($summary ?? ''),
    steps: @js($cleanSteps),
    organizationTypes: @js($organizationTypes),
    roleLabels: @js($roleLabels),
    fixedApplicabilityRoles: @js($fixedApplicabilityRoles),
    defaultTypes: @js(\App\Services\OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES),
    savedRoutes: @js($savedRoutes),
    fieldErrors: @js($formErrors),
    rules: @js($cleanRules),
})"
     @workflow-reset="resetTab()"
     @if(isset($previewVersion))
         x-effect="if (!editingDraft || selectedVersion !== @js($previewVersion->id)) resetTab()"
     @endif
     class="workflow-builder-wrapper flex min-h-0 flex-1 flex-col">

    {{-- Builder Tabs Navigation --}}
    <div class="workflow-builder-tabs shrink-0" role="tablist" aria-label="Template builder sections">
        <button type="button"
                @click="goTo('general')"
                :class="{ 'is-active': activeTab === 'general' }"
                class="workflow-builder-tab-btn"
                role="tab"
                :aria-selected="activeTab === 'general'">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>1. Basic Details</span>
        </button>
        <button type="button"
                @click="goTo('steps')"
                :class="{ 'is-active': activeTab === 'steps' }"
                class="workflow-builder-tab-btn"
                role="tab"
                :aria-selected="activeTab === 'steps'">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
            <span>2. Review Steps (<span x-text="steps.length"></span>)</span>
        </button>
        <button type="button"
                @click="goTo('rules')"
                :class="{ 'is-active': activeTab === 'rules' }"
                class="workflow-builder-tab-btn"
                role="tab"
                :aria-selected="activeTab === 'rules'">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
            <span>3. Who Uses This (<span x-text="rules.length"></span>)</span>
        </button>
    </div>

    <div x-ref="body" class="min-h-0 flex-1 overflow-y-auto overscroll-contain [scrollbar-gutter:stable]">
    {{-- Tab 1: Basic Details --}}
    <div x-show="activeTab === 'general'" x-cloak class="p-5 space-y-4">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <span class="inline-flex items-center gap-1.5">
                    <label for="{{ $formUid }}_template_name" class="form-label">
                        Workflow Name <span class="text-red-500">*</span>
                    </label>
                    <x-help-tip text="This name appears to student officers, faculty advisers, and reviewers." label="About the workflow name" />
                </span>
                <input type="text"
                       id="{{ $formUid }}_template_name"
                       name="template_name"
                       x-model="templateName"
                       class="form-input @if(isset($formErrors['template_name'])) form-input-error @endif"
                       placeholder="e.g. Student Organization Campus Event Approval"
                       required>
                @if(isset($formErrors['template_name'])) <p class="form-error" role="alert">{{ $formErrors['template_name'][0] }}</p> @endif
            </div>

            <div>
                <span class="inline-flex items-center gap-1.5">
                    <label for="{{ $formUid }}_summary" class="form-label">
                        Summary of Changes
                    </label>
                    <x-help-tip text="Briefly describe what changed in this version." label="About the summary" />
                </span>
                <input type="text"
                       id="{{ $formUid }}_summary"
                       name="summary"
                       x-model="summary"
                       class="form-input @if(isset($formErrors['summary'])) form-input-error @endif"
                       placeholder="e.g. Added College Dean clearance step">
                @if(isset($formErrors['summary'])) <p class="form-error" role="alert">{{ $formErrors['summary'][0] }}</p> @endif
            </div>
        </div>

        <div>
            <label for="{{ $formUid }}_template_description" class="form-label">Description</label>
            <textarea id="{{ $formUid }}_template_description"
                      name="template_description"
                      x-model="templateDescription"
                      rows="2"
                      class="form-input @if(isset($formErrors['template_description'])) form-input-error @endif"
                      placeholder="Describe the activities or student groups this approval route applies to."></textarea>
            @if(isset($formErrors['template_description'])) <p class="form-error" role="alert">{{ $formErrors['template_description'][0] }}</p> @endif
        </div>

    </div>

    {{-- Tab 2: Approval Steps --}}
    <div x-show="activeTab === 'steps'" x-cloak class="p-5 space-y-4">
        {{-- Toolbar with Presets & Add Step --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-3 rounded-lg bg-(--color-surface-raised) border border-(--color-border)">
            <div>
                <div class="inline-flex items-center gap-1.5">
                    <h4 class="text-xs font-bold text-(--color-text-tertiary)">Approval steps in order</h4>
                    <x-help-tip text="Order the review steps and choose which earlier steps must finish before each reviewer can act." label="About review steps" />
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-md shadow-xs" role="group">
                    <button type="button"
                            @click="applyPreset('standard')"
                            class="px-2.5 py-1 text-xs font-medium text-(--color-text-secondary) bg-(--color-surface) border border-(--color-border) rounded-l-md hover:bg-(--color-surface-raised)">
                        Simple 4-Step (President to OSA)
                    </button>
                    <button type="button"
                            @click="applyPreset('multi_tier')"
                            class="px-2.5 py-1 text-xs font-medium text-(--color-text-secondary) bg-(--color-surface) border-t border-b border-r border-(--color-border) rounded-r-md hover:bg-(--color-surface-raised)">
                        Complete 7-Step (President to OSA)
                    </button>
                </div>
                <span class="inline-flex items-center gap-1.5">
                    <button type="button"
                            @click="addStep()"
                            :disabled="steps.length >= 20"
                            class="btn btn-primary btn-sm">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>+ Add Step</span>
                    </button>
                    <x-help-tip x-show="steps.length >= 20" x-cloak text="A draft can have up to 20 review steps." label="Why adding a step is unavailable" />
                </span>
            </div>
        </div>

        @if(isset($formErrors['steps']))
            <p id="{{ $formUid }}_steps_error" class="form-error" role="alert">{{ $formErrors['steps'][0] }}</p>
        @endif

        {{-- Step Cards List --}}
        <p x-show="steps.length === 0" class="text-sm text-(--color-text-secondary)">No review steps yet.</p>

        <div class="space-y-3" aria-label="Review steps" role="group"
             @if(isset($formErrors['steps'])) aria-describedby="{{ $formUid }}_steps_error" @endif>
            <template x-for="(step, index) in steps" :key="index">
                <div class="workflow-builder-step-card" :class="`workflow-pipeline-node--${step.step_type}`">
                    {{-- Hidden order input ensuring 1-based order is submitted --}}
                    <input type="hidden" :name="`steps[${index}][display_order]`" :value="step.display_order">

                    <p class="form-error" role="alert" x-text="fieldError(index, 'id') || fieldError(index, 'display_order')"></p>

                    {{-- Step Header Row --}}
                    <div class="flex items-center justify-between gap-3 pb-3 border-b border-(--color-border)">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="workflow-node-order" x-text="step.display_order"></span>
                            <span class="workflow-node-type-badge" x-text="step.step_type"></span>
                            <span class="text-xs font-semibold text-(--color-text-primary) truncate" x-text="step.title || 'Untitled step'"></span>
                        </div>

                        <div class="workflow-step-actions">
                            <span class="inline-flex items-center gap-1.5">
                                <button type="button"
                                        @click="moveUp(index)"
                                        :disabled="index === 0"
                                        class="workflow-step-btn"
                                        title="Move earlier">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                                </button>
                                <x-help-tip x-show="index === 0" x-cloak text="This step is already first." label="Why Move earlier is unavailable" />
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <button type="button"
                                        @click="moveDown(index)"
                                        :disabled="index === steps.length - 1"
                                        class="workflow-step-btn"
                                        title="Move later">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <x-help-tip x-show="index === steps.length - 1" x-cloak text="This step is already last." label="Why Move later is unavailable" />
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <button type="button"
                                        @click="duplicateStep(index)"
                                        :disabled="steps.length >= 20"
                                        class="workflow-step-btn"
                                        title="Duplicate step">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                                <x-help-tip x-show="steps.length >= 20" x-cloak text="A draft can have up to 20 review steps." label="Why Duplicate step is unavailable" />
                            </span>
                            <button type="button"
                                    @click="removeStep(index)"
                                    class="workflow-step-btn workflow-step-btn--delete"
                                    title="Delete step">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </div>

                    {{-- Step Configuration Form Fields --}}
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="form-label text-xs">Step title <span class="text-red-500">*</span></label>
                            <input type="text"
                                   :name="`steps[${index}][title]`"
                                   x-model="step.title"
                                   @input="autoSlug(index)"
                                   class="form-input text-xs"
                                   placeholder="e.g. Faculty Adviser endorsement"
                                   required>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'title')"></p>
                        </div>

                        <div>
                            <span class="inline-flex items-center gap-1.5">
                                <label class="form-label text-xs">Step code (system ID) <span class="text-red-500">*</span></label>
                                <x-help-tip text="The code starts from the step title. Use letters, numbers, hyphens, or underscores." label="About the step code" />
                            </span>
                            <input type="text"
                                   :name="`steps[${index}][step_key]`"
                                   x-model="step.step_key"
                                   class="form-input text-xs tabular-nums"
                                   placeholder="e.g. adviser_endorsement"
                                   pattern="^[A-Za-z0-9_-]+$"
                                   required>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'step_key')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Type of review</label>
                            <select :name="`steps[${index}][step_type]`"
                                    x-model="step.step_type"
                                    class="form-input form-select text-xs">
                                <option value="endorsement">Endorsement (Adviser or officer recommendation)</option>
                                <option value="clearance">Clearance (Safety, venue, or budget verification)</option>
                                <option value="review">Document review (requirements and paperwork check)</option>
                                <option value="approval">Official approval (administrative sign-off)</option>
                                <option value="intake">Submission intake (initial submission verification)</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'step_type')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Approval stage</label>
                            <input type="text"
                                   :name="`steps[${index}][phase]`"
                                   x-model="step.phase"
                                   class="form-input text-xs"
                                   placeholder="e.g. Endorsement, Clearance, Final Approval">
                            <p class="form-error" role="alert" x-text="fieldError(index, 'phase')"></p>
                        </div>

                        <div>
                            <input type="hidden" :name="'steps[' + index + '][id]'" :value="step.id || ''">
                            <label :for="'{{ $formUid }}_reviewer_' + index" class="form-label text-xs">Who Reviews This Step?</label>
                            <select :id="'{{ $formUid }}_reviewer_' + index"
                                    :name="'steps[' + index + '][assigned_role]'"
                                    x-model="step.assigned_role"
                                    @change="if (fixedApplicabilityRoles.includes(step.assigned_role)) step.organization_types = []; if (isPresidentStep(step)) { step.is_required = true; step.prerequisites = []; }"
                                    :aria-describedby="'{{ $formUid }}_reviewer_error_' + index"
                                    :aria-invalid="!!fieldError(index, 'assigned_role') || (!!step.assigned_role && !Object.hasOwn(roleLabels, step.assigned_role))"
                                    class="form-input form-select text-xs">
                                <option value="">Select a reviewer</option>
                                <template x-if="step.assigned_role && !Object.hasOwn(roleLabels, step.assigned_role)">
                                    <option :value="step.assigned_role" x-text="step.assigned_role" selected></option>
                                </template>
                                @foreach ($roleLabels as $role => $label)
                                    @if($role === 'proponent')
                                        <template x-if="!isOrganizer && !isParticipant"><option value="{{ $role }}">{{ $label }}</option></template>
                                    @elseif(in_array($role, ['venue_custodian', 'chief_security'], true))
                                        <template x-if="!isParticipant"><option value="{{ $role }}">{{ $label }}</option></template>
                                    @else
                                        <option value="{{ $role }}">{{ $label }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <p :id="'{{ $formUid }}_reviewer_error_' + index" class="form-error" role="alert"
                               x-text="fieldError(index, 'assigned_role') || (step.assigned_role && !Object.hasOwn(roleLabels, step.assigned_role) ? 'Select a supported reviewer role before publishing.' : '')"></p>
                        </div>

                        <div>
                            <label :for="'{{ $formUid }}_scope_' + index" class="form-label text-xs">Office / scope level</label>
                            <select :name="`steps[${index}][assigned_scope]`"
                                    :id="'{{ $formUid }}_scope_' + index"
                                    x-model="step.assigned_scope"
                                    class="form-input form-select text-xs">
                                <option value="organization">Within the student organization</option>
                                <option value="department">Academic department</option>
                                <option value="college">Academic college</option>
                                <option value="venue">Managed venue</option>
                                <option value="university">University-Wide (OSA / Admin)</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'assigned_scope')"></p>
                        </div>

                        <fieldset class="sm:col-span-2"
                                  :aria-describedby="'{{ $formUid }}_applies_error_' + index">
                            <legend class="form-label text-xs">
                                <span class="inline-flex items-center gap-1.5">
                                    Applies to
                                    <x-help-tip label="About applicable organization types">
                                        <span x-text="isPresidentStep(step)
                                            ? 'Policy sets which organization types need President endorsement, so these selections are fixed.'
                                            : (step.assigned_role === 'organization_head' && !isOrganizer)
                                                ? 'President endorsement applies to every organization type in this workflow, so these selections are fixed.'
                                                : step.assigned_role === 'venue_custodian'
                                                    ? 'Venue Custodian review applies to every organization type, so these selections are fixed.'
                                                    : step.assigned_role === 'osa'
                                                        ? 'OSA review applies to every organization type, so these selections are fixed.'
                                                        : 'Leave all types unchecked to apply to every organization type.'"></span>
                                    </x-help-tip>
                                </span>
                            </legend>
                            <input type="hidden" :name="'steps[' + index + '][organization_types][]'" value="">
                            <div class="flex flex-wrap gap-3">
                                @foreach ($organizationTypes as $type)
                                    <label class="inline-flex items-center gap-2 text-xs text-(--color-text-primary)">
                                        <input type="checkbox" value="{{ $type }}"
                                               :name="'steps[' + index + '][organization_types][]'"
                                               :checked="isPresidentStep(step) ? @js(\App\Models\ProposalProcessStep::requiresOrganizationEndorsement($type)) : (fixedApplicabilityRoles.includes(step.assigned_role) || step.organization_types.includes($el.value))"
                                               @change="step.organization_types = $el.checked ? [...step.organization_types, $el.value] : step.organization_types.filter(type => type !== $el.value)"
                                               :disabled="fixedApplicabilityRoles.includes(step.assigned_role)"
                                               class="rounded border-(--color-border) text-(--color-accent) focus:ring-(--color-accent)">
                                        {{ \App\Services\OrganizationManagementService::typeLabel($type) }}
                                    </label>
                                @endforeach
                            </div>
                            <p :id="'{{ $formUid }}_applies_error_' + index" class="form-error" role="alert"
                               x-text="fieldError(index, 'organization_types')"></p>
                        </fieldset>

                        <div class="sm:col-span-2">
                            <label class="form-label text-xs">Reviewer Guidelines &amp; Instructions</label>
                            <input type="text"
                                   :name="`steps[${index}][description]`"
                                   x-model="step.description"
                                   class="form-input text-xs"
                                   placeholder="Instructions or criteria shown to the reviewer when evaluating proposals...">
                            <p class="form-error" role="alert" x-text="fieldError(index, 'description')"></p>
                        </div>
                    </div>

                    {{-- Step Flags & Prerequisites Dependencies --}}
                    <div class="mt-3 pt-3 border-t border-(--color-border) flex flex-col gap-4">
                        {{-- Flags --}}
                        <div class="flex flex-wrap items-center gap-4">
                            <div class="inline-flex items-center gap-1.5">
                                <label class="inline-flex items-center gap-2 text-xs font-medium text-(--color-text-primary) cursor-pointer">
                                    <input type="hidden" :name="`steps[${index}][is_required]`" :value="isPresidentStep(step) ? 1 : 0">
                                    <input type="checkbox"
                                           :name="`steps[${index}][is_required]`"
                                           value="1"
                                           :checked="isPresidentStep(step) || step.is_required"
                                           @change="step.is_required = $el.checked"
                                           :disabled="isPresidentStep(step)"
                                           :aria-describedby="'{{ $formUid }}_required_error_' + index"
                                           :aria-invalid="!!fieldError(index, 'is_required')"
                                           class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span>Required</span>
                                </label>
                                <x-help-tip label="About the Required control">
                                    <span x-text="isPresidentStep(step)
                                        ? 'President endorsement is required for organizer workflows, so this setting is locked.'
                                        : 'A proposal must complete this step before the workflow can finish.'"></span>
                                </x-help-tip>
                            </div>
                            <p :id="'{{ $formUid }}_required_error_' + index" class="form-error" role="alert" x-text="fieldError(index, 'is_required')"></p>

                            <div class="inline-flex items-center gap-1.5">
                                <label class="inline-flex items-center gap-2 text-xs font-medium text-rose-700 dark:text-rose-400 cursor-pointer">
                                    <input type="hidden" :name="`steps[${index}][is_gate]`" value="0">
                                    <input type="checkbox"
                                           :name="`steps[${index}][is_gate]`"
                                           value="1"
                                           x-model="step.is_gate"
                                           :aria-describedby="'{{ $formUid }}_gate_error_' + index"
                                           :aria-invalid="!!fieldError(index, 'is_gate')"
                                           class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                    <span class="flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        Permit Gate
                                    </span>
                                </label>
                                <x-help-tip text="This step must be approved before an official event permit can be issued." label="About permit gates" />
                            </div>
                            <p :id="'{{ $formUid }}_gate_error_' + index" class="form-error" role="alert" x-show="fieldError(index, 'is_gate')"
                               x-text="fieldError(index, 'is_gate')"></p>
                        </div>

                        {{-- Prerequisites Selection from Earlier Steps --}}
                        <fieldset class="w-full min-w-0" :aria-describedby="'{{ $formUid }}_prerequisites_error_' + index">
                            <legend class="text-xs font-semibold text-(--color-text-secondary)">
                                <span class="inline-flex items-center gap-1.5">
                                    Prerequisites
                                    <x-help-tip label="About step prerequisites">
                                        <span x-text="isPresidentStep(step)
                                            ? 'President endorsement starts the organizer workflow and has no prerequisites.'
                                            : 'Choose earlier steps that must finish before this review starts.'"></span>
                                    </x-help-tip>
                                </span>
                            </legend>
                            <p :id="'{{ $formUid }}_prerequisites_error_' + index" class="form-error" role="alert"
                               x-text="fieldError(index, 'prerequisites')"></p>

                            {{-- Render submitted hidden inputs for prerequisites --}}
                            <template x-for="prereq in (isPresidentStep(step) ? [] : step.prerequisites)" :key="prereq">
                                <input type="hidden" :name="`steps[${index}][prerequisites][]`" :value="prereq">
                            </template>

                            <div class="workflow-prereq-checkbox-group">
                                <template x-for="earlier in (isPresidentStep(step) ? [] : getEarlierSteps(index))" :key="earlier.step_key">
                                    <label class="workflow-prereq-label" :class="{ 'is-selected': hasPrereq(index, earlier.step_key) }">
                                        <input type="checkbox"
                                               :checked="hasPrereq(index, earlier.step_key)"
                                               @change="togglePrereq(index, earlier.step_key)"
                                               class="sr-only">
                                        <span class="text-2xs font-bold" x-text="`Step ${earlier.display_order}:`"></span>
                                        <span x-text="earlier.title || earlier.step_key"></span>
                                        <svg x-show="hasPrereq(index, earlier.step_key)" class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    </label>
                                </template>
                                <span x-show="isPresidentStep(step) || getEarlierSteps(index).length === 0" class="text-xs text-(--color-text-tertiary)">None</span>
                            </div>
                        </fieldset>
                    </div>
                </div>
            </template>
        </div>

        @if ($savedRoutes !== [])
            <div class="p-4 rounded-lg bg-(--color-surface-raised) border border-(--color-border)">
                <span class="inline-flex items-center gap-1.5">
                                <label for="{{ $formUid }}_preview_type" class="form-label text-xs">Saved route preview by organization type</label>
                                <x-help-tip text="Save changes to refresh this preview." label="About the saved route preview" />
                            </span>
                <select id="{{ $formUid }}_preview_type" x-model="previewType" class="form-input form-select text-xs">
                    @foreach ($organizationTypes as $type)
                        <option value="{{ $type }}">{{ \App\Services\OrganizationManagementService::typeLabel($type) }}</option>
                    @endforeach
                </select>
                <ol class="grid gap-1 mt-2 text-xs" aria-live="polite">
                    <template x-for="step in savedRoutes[previewType]" :key="step.step_key">
                        <li>
                            <span class="font-semibold text-(--color-text-primary)" x-text="step.title"></span>
                            <span class="text-(--color-text-tertiary)"
                                  x-text="step.not_required ? ' · Not required' : (step.venue_gate ? ' · Managed on-campus venues only' : ' · Applies')"></span>
                        </li>
                    </template>
                </ol>
            </div>
        @else
        {{-- Live Stepper Flow Preview --}}
        <div class="p-4 rounded-lg bg-(--color-surface-raised) border border-(--color-border)">
            <h5 class="text-xs font-bold text-(--color-text-tertiary) mb-3 flex items-center gap-1.5">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                <span>Live approval flow preview</span>
            </h5>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <template x-for="(s, i) in steps" :key="i">
                    <div class="flex items-center gap-2">
                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-(--color-border) bg-(--color-surface) shadow-2xs">
                            <span class="workflow-node-order text-2xs" x-text="s.display_order"></span>
                            <span class="font-semibold text-(--color-text-primary)" x-text="s.title || 'Step ' + s.display_order"></span>
                            <span x-show="s.is_gate" class="text-rose-600 font-bold" title="Gate step">&bull; Gate</span>
                            <span class="text-2xs text-(--color-text-tertiary)" x-text="s.assigned_role ? `(${s.assigned_role})` : ''"></span>
                        </div>
                        <span x-show="i < steps.length - 1" class="text-(--color-text-tertiary) font-bold">&rarr;</span>
                    </div>
                </template>
            </div>
        </div>

        @endif

    </div>

    {{-- Tab 3: Who Uses This Workflow --}}
    <div x-show="activeTab === 'rules'" x-cloak class="p-5 space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-3 rounded-lg bg-(--color-surface-raised) border border-(--color-border)">
            <div>
                <div class="inline-flex items-center gap-1.5">
                    <h4 class="text-xs font-bold text-(--color-text-tertiary)">Automatic matching rules</h4>
                    <x-help-tip text="Eventia uses these rules to select a workflow when a proposal is submitted." label="About matching rules" />
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5">
                <button type="button"
                        @click="addRule()"
                        :disabled="rules.length >= 12"
                        class="btn btn-primary btn-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>+ Add Matching Rule</span>
                </button>
                <x-help-tip x-show="rules.length >= 12" x-cloak text="A draft can have up to 12 matching rules." label="Why adding a matching rule is unavailable" />
            </span>
        </div>

        @if(isset($formErrors['rules']))
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-xs text-red-700" role="alert">
                {{ $formErrors['rules'][0] }}
            </div>
        @endif

        <div class="space-y-3">
            <template x-for="(rule, index) in rules" :key="index">
                <div class="workflow-rule-card" :class="{ 'is-fallback': rule.is_default }">
                    <div class="workflow-rule-header pb-2 border-b border-(--color-border)">
                        <div class="flex items-center gap-2">
                            <span class="workflow-priority-badge" x-text="rule.is_default ? 'Default approval route' : `Priority level ${rule.priority}`"></span>
                            <span class="text-xs font-semibold text-(--color-text-secondary)" x-show="!rule.is_default" x-text="`Matching Rule #${index + 1}`"></span>
                        </div>
                        <span class="inline-flex items-center gap-1.5">
                            <button type="button"
                                    @click="removeRule(index)"
                                    :disabled="rules.length <= 1"
                                    class="workflow-step-btn workflow-step-btn--delete"
                                    title="Remove rule">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                            <x-help-tip x-show="rules.length <= 1" x-cloak text="The editor keeps the last matching rule. Set its status to Inactive to stop using it." label="Why Remove rule is unavailable" />
                        </span>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 mt-2">
                        <div>
                            <span class="inline-flex items-center gap-1.5">
                                <label class="form-label text-xs">Match priority</label>
                                <x-help-tip text="Higher numbers are checked first." label="About match priority" />
                            </span>
                            <input type="number"
                                   :name="`rules[${index}][priority]`"
                                   x-model="rule.priority"
                                   min="-1000"
                                   max="1000"
                                   class="form-input text-xs"
                                   required>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'priority', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Organizer role</label>
                            <select :name="`rules[${index}][organizer_role]`"
                                    x-model="rule.organizer_role"
                                    class="form-input form-select text-xs">
                                <option value="">Any organizer role</option>
                                <option value="organizer">Primary lead organizer</option>
                                <option value="co_organizer">Co-Organizer</option>
                                <option value="participant">Participating group</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'organizer_role', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Organization type</label>
                            <select :name="`rules[${index}][organization_type]`"
                                    x-model="rule.organization_type"
                                    class="form-input form-select text-xs">
                                <option value="">Any organization type</option>
                                @foreach($organizationTypes as $type)
                                    <option value="{{ $type }}">{{ \App\Services\OrganizationManagementService::typeLabel($type) }}</option>
                                @endforeach
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'organization_type', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">College affiliation</label>
                            <select :name="`rules[${index}][college_id]`"
                                    x-model="rule.college_id"
                                    class="form-input form-select text-xs">
                                <option value="">Any college</option>
                                @foreach($colleges as $college)
                                    <option value="{{ $college->id }}">{{ $college->code }} — {{ $college->name }}</option>
                                @endforeach
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'college_id', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Event scope</label>
                            <select :name="`rules[${index}][event_domain]`"
                                    x-model="rule.event_domain"
                                    class="form-input form-select text-xs">
                                <option value="">Any event scope</option>
                                <option value="student_affairs">Student Affairs &amp; Campus Life</option>
                                <option value="academic_unit">Academic &amp; Departmental</option>
                                <option value="academic_records">Academic records</option>
                                <option value="hr">Faculty / staff affairs</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'event_domain', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Event location</label>
                            <select :name="`rules[${index}][location_type]`"
                                    x-model="rule.location_type"
                                    class="form-input form-select text-xs">
                                <option value="">Any location</option>
                                <option value="on-campus">On-Campus (University Grounds &amp; Facilities)</option>
                                <option value="off-campus">Off-campus (outside the university)</option>
                                <option value="online">Online / virtual event</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'location_type', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Activity type</label>
                            <input type="text"
                                   :name="`rules[${index}][activity_category]`"
                                   x-model="rule.activity_category"
                                   class="form-input text-xs"
                                   placeholder="e.g. General Assembly, Workshop, Sportsfest">
                            <p class="form-error" role="alert" x-text="fieldError(index, 'activity_category', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Rule status</label>
                            <select :name="`rules[${index}][status]`"
                                    x-model="rule.status"
                                    class="form-input form-select text-xs">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <p class="form-error" role="alert" x-text="fieldError(index, 'status', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Active from</label>
                            <input type="datetime-local"
                                   :name="`rules[${index}][effective_start]`"
                                   x-model="rule.effective_start"
                                   class="form-input text-xs">
                            <p class="form-error" role="alert" x-text="fieldError(index, 'effective_start', 'rules')"></p>
                        </div>

                        <div>
                            <label class="form-label text-xs">Active until</label>
                            <input type="datetime-local"
                                   :name="`rules[${index}][effective_end]`"
                                   x-model="rule.effective_end"
                                   class="form-input text-xs">
                            <p class="form-error" role="alert" x-text="fieldError(index, 'effective_end', 'rules')"></p>
                        </div>

                        <div class="sm:col-span-2 flex items-center gap-1.5 pt-5">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-(--color-text-primary) cursor-pointer">
                                <input type="hidden" :name="`rules[${index}][is_default]`" value="0">
                                <input type="checkbox"
                                       :name="`rules[${index}][is_default]`"
                                       value="1"
                                       x-model="rule.is_default"
                                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                <span>Default approval route</span>
                            </label>
                            <x-help-tip text="Use this rule when no specific matching rule fits the proposal." label="About the default rule" />
                            <p class="form-error" role="alert" x-text="fieldError(index, 'is_default', 'rules')"></p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

    </div>
    </div>

    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-(--color-border) bg-(--color-surface) px-4 py-3">
        <div class="flex flex-wrap gap-2">
            <button type="button" x-show="tabIndex > 0" x-cloak @click="goTo(tabs[tabIndex - 1])" class="btn btn-secondary btn-sm">
                Back
            </button>
            <button type="button" x-show="tabIndex < tabs.length - 1" @click="goTo(tabs[tabIndex + 1])" class="btn btn-secondary btn-sm">
                Continue
            </button>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">{{ $submitLabel }}</button>
    </div>
</div>
