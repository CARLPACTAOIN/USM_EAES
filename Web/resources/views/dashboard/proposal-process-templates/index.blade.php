<x-layouts.app :title="'Approval routes — Eventia'">
    @php
        $stats = $stats ?? [
            'total_templates' => $templates->total(),
            'active_versions' => \App\Models\ProposalProcessTemplateVersion::query()->where('status', \App\Models\ProposalProcessTemplateVersion::STATUS_PUBLISHED)->count(),
            'draft_versions' => \App\Models\ProposalProcessTemplateVersion::query()->where('status', \App\Models\ProposalProcessTemplateVersion::STATUS_DRAFT)->count(),
            'total_runs' => \App\Models\ProposalWorkflowRun::query()->count(),
        ];

        $targetVersionId = request('version');
        $listFilters = array_filter(request()->only(['q', 'status']), 'is_string');
        $createHasErrors = old('workflow_form') === 'create' && $errors->any();
        $publishErrorVersion = session('publish_error_version');
        $publishErrorVisible = $templates->contains(fn ($template) => $template->versions->contains('id', $publishErrorVersion));
        $supersededHelp = 'A newer published version replaced this one. Proposals already routed through it keep their route.';
        $versionStatusLabels = ['active_default' => 'Active default', 'superseded' => 'Superseded'];

        $statusBadgeClasses = [
            'active_default' => 'border-(--color-accent) bg-(--color-accent-light) text-(--color-accent)',
            'superseded' => 'border-(--color-border) bg-(--color-surface-raised) text-(--color-text-secondary)',
            'draft' => 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800/40 dark:bg-amber-950/30 dark:text-amber-300',
            'published' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/40 dark:bg-emerald-950/30 dark:text-emerald-300',
            'retired' => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
            'active' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/40 dark:bg-emerald-950/30 dark:text-emerald-300',
            'archived' => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];

        $typeColors = [
            'endorsement' => 'text-emerald-700 bg-emerald-50 border-emerald-200 dark:text-indigo-300 dark:bg-indigo-950/40 dark:border-indigo-800/40',
            'clearance' => 'text-emerald-700 bg-emerald-50 border-emerald-200 dark:text-purple-300 dark:bg-purple-950/40 dark:border-purple-800/40',
            'review' => 'text-amber-700 bg-amber-50 border-amber-200 dark:text-amber-300 dark:bg-amber-950/40 dark:border-amber-800/40',
            'approval' => 'text-emerald-700 bg-emerald-50 border-emerald-200 dark:text-emerald-300 dark:bg-emerald-950/40 dark:border-emerald-800/40',
            'intake' => 'text-sky-700 bg-sky-50 border-sky-200 dark:text-sky-300 dark:bg-sky-950/40 dark:border-sky-800/40',
        ];

        $roleLabels = \App\Services\ProposalWorkflowAssignmentResolver::REVIEWER_ROLES;

        $templateFilters = $templates->getCollection()->mapWithKeys(fn ($template) => [$template->id => [
            'name' => $template->name,
            'description' => $template->description,
            'status' => $template->status,
            'hasDraft' => $template->versions->contains('status', 'draft'),
        ]]);

        $scopeLabels = [
            'organization' => 'Club / organization level',
            'department' => 'Department level',
            'college' => 'College level',
            'venue' => 'Managed venue',
            'university' => 'Campus / university-wide',
        ];

        $stepTypeLabels = [
            'endorsement' => 'Endorsement',
            'clearance' => 'Clearance',
            'review' => 'Document review',
            'approval' => 'Official approval',
            'intake' => 'Submission intake',
        ];
    @endphp

    <div class="workflow-templates-page"
         x-data="{
             searchQuery: @js($listFilters['q'] ?? ''),
             statusFilter: @js($listFilters['status'] ?? 'all'),
             templateFilters: @js($templateFilters),
             filterUrl(href) {
                 const url = new URL(href);
                 const filters = { q: this.searchQuery.trim(), status: this.statusFilter === 'all' ? '' : this.statusFilter };
                 for (const [key, value] of Object.entries(filters)) {
                     if (value) url.searchParams.set(key, value);
                     else url.searchParams.delete(key);
                 }
                 return url;
             },
             syncFilters() {
                 window.history.replaceState(window.history.state, '', this.filterUrl(window.location.href));
                 this.$refs.pagination?.querySelectorAll('a[href]').forEach(link => {
                     link.href = this.filterUrl(link.href);
                 });
             },
             matchesFilter(template) {
                 const q = this.searchQuery.toLowerCase().trim();
                 const name = (template.name || '').toLowerCase();
                 const desc = (template.description || '').toLowerCase();
                 const matchesQuery = !q || name.includes(q) || desc.includes(q);

                 if (!matchesQuery) return false;

                 if (this.statusFilter === 'all') return true;
                 if (this.statusFilter === 'active') return template.status === 'active';
                 if (this.statusFilter === 'archived') return template.status === 'archived';
                 if (this.statusFilter === 'has_draft') return template.hasDraft === true;
                 return true;
             }
         }"
         x-init="$watch('searchQuery', () => syncFilters()); $watch('statusFilter', () => syncFilters())">

        <x-page-header title="Approval routes" description="Set who reviews student event proposals and in what order.">
            <x-slot:actions>
                <button type="button"
                        data-modal-open="workflow-help-modal"
                        class="btn btn-secondary cursor-pointer"
                        title="Learn how approval routes work">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>How it works</span>
                </button>
                <button type="button"
                        data-modal-open="create-template-modal"
                        class="btn btn-primary cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New approval route</span>
                </button>
            </x-slot:actions>
        </x-page-header>

        {{-- Flash Feedback Messages --}}
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800/40 dark:bg-emerald-950/40 dark:text-emerald-300 flex items-center justify-between" role="status">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 text-lg leading-none">&times;</button>
            </div>
        @endif

        @if($errors->any() && ! $createHasErrors && ! $publishErrorVisible)
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800/40 dark:bg-red-950/40 dark:text-red-300 flex items-start justify-between" role="alert">
                <div class="flex items-start gap-2">
                    <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <strong class="font-semibold">Please check the following before continuing:</strong>
                        <ul class="list-disc list-inside mt-1 space-y-0.5 text-xs">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-red-600 hover:text-red-800 text-lg leading-none">&times;</button>
            </div>
        @endif

        <x-ledger :items="[
            ['label' => 'Approval route catalog', 'value' => $stats['total_templates']],
            ['label' => 'Active approval routes', 'value' => $stats['active_versions']],
            ['label' => 'Draft versions', 'value' => $stats['draft_versions']],
            ['label' => 'Proposals processed', 'value' => $stats['total_runs']],
        ]" />

        {{-- Search and Filter Controls --}}
        <div class="workflow-control-bar">
            <div class="workflow-search-wrap">
                <span class="workflow-search-icon" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </span>
                <input type="text"
                       x-model="searchQuery"
                       placeholder="Search approval routes"
                       aria-label="Search approval routes"
                       class="form-input workflow-search-input">
                <button type="button"
                        x-show="searchQuery.length > 0"
                        @click="searchQuery = ''"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-xs text-slate-400 hover:text-slate-600">
                    &times;
                </button>
            </div>

            <div class="flex flex-wrap gap-x-4" role="group" aria-label="Approval route filters">
                <button type="button"
                        @click="statusFilter = 'all'"
                        :class="{ 'is-current': statusFilter === 'all' }"
                        :aria-pressed="statusFilter === 'all'"
                        class="view-tab">
                    <span>All approval routes</span>
                    <span class="text-2xs opacity-75">({{ $templates->total() }})</span>
                </button>
                <button type="button"
                        @click="statusFilter = 'active'"
                        :class="{ 'is-current': statusFilter === 'active' }"
                        :aria-pressed="statusFilter === 'active'"
                        class="view-tab">
                    <span>Active</span>
                </button>
                <button type="button"
                        @click="statusFilter = 'has_draft'"
                        :class="{ 'is-current': statusFilter === 'has_draft' }"
                        :aria-pressed="statusFilter === 'has_draft'"
                        class="view-tab">
                    <span>Has drafts</span>
                </button>
                <button type="button"
                        @click="statusFilter = 'archived'"
                        :class="{ 'is-current': statusFilter === 'archived' }"
                        :aria-pressed="statusFilter === 'archived'"
                        class="view-tab">
                    <span>Archived</span>
                </button>
            </div>
        </div>

        {{-- Workflow Cards Listing --}}
        <section class="space-y-4" aria-label="Approval routes list">
            @forelse($templates as $template)
                @php
                    $templateHasDraft = $templateFilters[$template->id]['hasDraft'];
                    $initialVersionId = ($targetVersionId && $template->versions->contains('id', $targetVersionId))
                        ? $targetVersionId
                        : $defaultVersions[$template->id];
                @endphp

                <article class="workflow-card"
                         x-data="{
                             open: @js($loop->first || ($targetVersionId && $template->versions->contains('id', $targetVersionId))),
                             selectedVersion: @js($initialVersionId),
                             editingDraft: @js($errors->any() && old('_method') === 'PUT' && $targetVersionId && $initialVersionId === $targetVersionId
                                 && $template->versions->firstWhere('id', $initialVersionId)?->status === 'draft')
                         }"
                         x-show="matchesFilter(templateFilters[@js($template->id)])"
                         x-transition>

                    @php($currentVersion = $template->versions->firstWhere('id', $initialVersionId))
                    <h2 class="template-head">
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="template-{{ $template->id }}">
                            <span class="record-main">
                                <strong>{{ $template->name }}</strong>
                                <span>{{ $template->description ?: 'No description provided.' }}</span>
                            </span>
                            <span class="template-sum">
                                <span>Version {{ $currentVersion?->version_number ?? 'none' }}, {{ $currentVersion?->steps->count() ?? 0 }} steps</span>
                                <span class="badge badge-{{ $template->status }}">{{ str($template->status)->headline() }}</span>
                                @if($templateHasDraft)<span class="badge badge-pending">Has draft</span>@endif
                            </span>
                        </button>
                    </h2>
                    <div id="template-{{ $template->id }}" class="template-body" x-show="open" @if(! $loop->first && ! ($targetVersionId && $template->versions->contains('id', $targetVersionId))) x-cloak @endif>
                    <p class="template-meta">Created {{ $template->created_at->format('M d, Y') }}@if($template->creator) by {{ $template->creator->name }}@endif</p>
                    {{-- Version Pills Navigation Bar --}}
                    <div class="workflow-version-pills-bar" role="tablist" aria-label="Version selection">
                        <span class="text-xs font-bold text-(--color-text-tertiary) mr-1">Route versions:</span>
                        @foreach($template->versions as $version)
                            @php($displayStatus = $versionStatuses[$version->id])
                            <span class="inline-flex items-center gap-1.5">
                            <button type="button"
                                    @click="selectedVersion = '{{ $version->id }}'; editingDraft = false"
                                    :class="{ 'is-active': selectedVersion === '{{ $version->id }}' }"
                                    class="workflow-version-pill"
                                    role="tab"
                                    :aria-selected="selectedVersion === '{{ $version->id }}'">
                                <span aria-hidden="true" class="workflow-status-dot workflow-status-dot--{{ $displayStatus === 'superseded' ? 'retired' : $version->status }}"></span>
                                <span>Version {{ $version->version_number }}</span>
                                <span class="badge {{ $statusBadgeClasses[$displayStatus] }}">
                                    {{ $versionStatusLabels[$displayStatus] ?? str($displayStatus)->headline() }}
                                </span>
                                @if($version->workflow_runs_count > 0)
                                    <span class="px-1.5 py-0.2 rounded-full text-2xs bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300 font-bold">
                                        {{ $version->workflow_runs_count }} {{ Str::plural('proposal', $version->workflow_runs_count) }}
                                    </span>
                                @endif
                            </button>
                            @if($displayStatus === 'superseded')
                                <x-help-tip :text="$supersededHelp" label="About this superseded version" />
                            @endif
                            </span>
                        @endforeach
                    </div>

                    {{-- Version Content Panes --}}
                    <div class="workflow-version-content">
                        @foreach($template->versions as $version)
                            @php($displayStatus = $versionStatuses[$version->id])
                            <div x-show="selectedVersion === '{{ $version->id }}'"
                                 id="version-{{ $version->id }}"
                                 class="{{ $targetVersionId === $version->id ? 'ring-2 ring-(--color-accent) rounded-lg p-2' : '' }}">

                                @if($publishErrorVersion === $version->id && $errors->any())
                                    <ul id="publish-errors-{{ $version->id }}" role="alert"
                                        class="mb-3 list-inside list-disc rounded-md border border-(--color-destructive) bg-(--color-destructive-light) p-3 text-sm text-(--color-destructive)">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                {{-- Version Summary & Action Banner --}}
                                <div class="workflow-version-banner">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-sm font-bold text-(--color-text-primary)">
                                                Version {{ $version->version_number }}
                                            </h3>
                                            <span class="badge {{ $statusBadgeClasses[$displayStatus] }}">
                                                {{ $versionStatusLabels[$displayStatus] ?? str($displayStatus)->headline() }}
                                            </span>
                                            @if($version->workflow_runs_count > 0)
                                                <span class="rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-2xs font-bold text-sky-700 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300">
                                                    {{ $version->workflow_runs_count }} {{ Str::plural('proposal', $version->workflow_runs_count) }} using this version
                                                </span>
                                            @endif
                                        </div>

                                        <p class="text-xs text-(--color-text-secondary)">
                                            <strong class="font-medium text-(--color-text-primary)">What changed:</strong>
                                            {{ $version->summary ?: 'Initial approval route setup.' }}
                                        </p>

                                        <div class="flex flex-wrap items-center gap-3 text-2xs text-(--color-text-tertiary) pt-0.5">
                                            @if($version->status === 'published' && $version->published_at)
                                                <span>Published {{ $version->published_at->format('M d, Y g:i A') }} @if($version->publisher)&middot; by {{ $version->publisher->name }}@endif</span>
                                            @elseif($version->status === 'retired' && $version->retired_at)
                                                <span>Retired {{ $version->retired_at->format('M d, Y g:i A') }} @if($version->retirer)&middot; by {{ $version->retirer->name }}@endif</span>
                                            @else
                                                <span>Draft started {{ $version->created_at->format('M d, Y') }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Actions Toolbar --}}
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if($version->status === 'draft')
                                            <button type="button"
                                                    @click="editingDraft = !editingDraft"
                                                    class="btn btn-secondary btn-sm">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                                <span x-text="editingDraft ? 'Close editor' : 'Edit steps & rules'"></span>
                                            </button>

                                            <form method="POST"
                                                  action="{{ route('dashboard.proposal-process-template-versions.publish', ['version' => $version->id, 'page' => $templates->currentPage()]) }}"
                                                  data-confirm-title="Publish this approval route?" data-confirm-action="Publish version" data-confirm="Once published, it becomes active for incoming event proposals, and its steps will be locked so ongoing reviews stay consistent. You can make future changes by creating a new version draft at any time.">
                                                @csrf
                                                <button type="submit" class="btn btn-primary btn-sm">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                                    <span>Publish version</span>
                                                </button>
                                            </form>
                                            @if($templateManagement->draftDeletionError($version) === null)
                                                <form method="POST" action="{{ route('dashboard.proposal-process-template-versions.destroy', $version) }}"
                                                      data-confirm-title="Delete this approval route draft?" data-confirm-action="Delete draft"
                                                      data-confirm="This draft version, its steps, and its rules will be deleted permanently." data-confirm-destructive>
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-destructive btn-sm">Delete draft</button>
                                                </form>
                                            @endif
                                        @else
                                            <form method="POST" action="{{ route('dashboard.proposal-process-template-versions.draft', $version) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-secondary btn-sm" title="Make a new editable draft based on this version">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2"/></svg>
                                                    <span>New Draft from v{{ $version->version_number }}</span>
                                                </button>
                                            </form>
                                        @endif

                                        @if($version->status === 'published')
                                            <form method="POST"
                                                  action="{{ route('dashboard.proposal-process-template-versions.retire', $version) }}"
                                                  data-confirm-title="Retire this approval route?" data-confirm-action="Retire version" data-confirm="Future event proposals will no longer use it, but existing proposals currently in review will finish normally." data-confirm-destructive>
                                                @csrf
                                                <button type="submit" class="btn btn-secondary btn-sm text-slate-600 hover:text-slate-900" title="Retire this version">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                                    <span>Retire</span>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>

                                {{-- Inline Draft Editor (When in Draft and editingDraft is toggled) --}}
                                @if($version->status === 'draft')
                                    <div x-show="editingDraft" x-cloak class="mt-4">
                                        <form method="POST"
                                              action="{{ route('dashboard.proposal-process-template-versions.update', ['version' => $version->id, 'page' => $templates->currentPage()]) }}"
                                              novalidate class="flex max-h-[calc(100dvh-5rem)] flex-col">
                                            @csrf
                                            @method('PUT')
                                            @php($draftHasErrors = $targetVersionId === $version->id && old('_method') === 'PUT' && $errors->any())
                                            @php($draftInput = $draftHasErrors ? session()->getOldInput() : [])
                                            @include('dashboard.proposal-process-templates.partials.template-version-form', [
                                                'previewVersion' => $version,
                                                'showFormErrors' => $draftHasErrors,
                                                'templateName' => data_get($draftInput, 'template_name', $template->name),
                                                'templateDescription' => data_get($draftInput, 'template_description', $template->description),
                                                'summary' => data_get($draftInput, 'summary', $version->summary),
                                                'steps' => data_get($draftInput, 'steps', $version->steps->map(fn($s) => [
                                                    'display_order' => $s->display_order,
                                                    'id' => $s->id,
                                                    'step_key' => $s->step_key,
                                                    'title' => $s->title,
                                                    'description' => $s->description,
                                                    'step_type' => $s->step_type,
                                                    'phase' => $s->phase,
                                                    'assigned_role' => $s->condition_config['assigned_role'] ?? '',
                                                    'organization_types' => $s->condition_config['organization_types'] ?? [],
                                                    'assigned_scope' => $s->condition_config['assigned_scope'] ?? 'organization',
                                                    'is_required' => $s->is_required,
                                                    'is_gate' => $s->is_gate,
                                                    'prerequisites' => $s->prerequisiteSteps->pluck('step_key')->all(),
                                                ])->all()),
                                                'rules' => data_get($draftInput, 'rules', $version->applicabilityRules->map(fn($r) => [
                                                    'priority' => $r->priority,
                                                    'organizer_role' => $r->organizer_role,
                                                    'organization_type' => $r->organization_type,
                                                    'college_id' => $r->college_id,
                                                    'event_domain' => $r->event_domain,
                                                    'activity_category' => $r->activity_category,
                                                    'location_type' => $r->location_type,
                                                    'status' => $r->status,
                                                    'effective_start' => $r->effective_start?->format('Y-m-d\TH:i'),
                                                    'effective_end' => $r->effective_end?->format('Y-m-d\TH:i'),
                                                    'is_default' => $r->is_default,
                                                ])->all()),
                                                'stepTypes' => $stepTypes,
                                                'organizationTypes' => $organizationTypes,
                                                'colleges' => $colleges,
                                                'submitLabel' => 'Save changes',
                                                'formId' => 'edit_version_' . $version->id,
                                            ])
                                        </form>
                                    </div>
                                @endif

                                {{-- Read-Only Pipeline & Rules Inspection View --}}
                                <div x-show="!editingDraft" class="space-y-6">
                                    {{-- Process Pipeline Stepper View --}}
                                    <div class="workflow-pipeline-container">
                                        <div class="workflow-pipeline-title-row">
                                            <h4 class="text-xs font-bold text-(--color-text-tertiary)">
                                                Approval Steps ({{ $version->steps->count() }} in sequence)
                                            </h4>
                                            <span class="text-2xs text-(--color-text-tertiary)">
                                                Each office reviews in sequence. Next reviewer is notified once earlier steps are approved.
                                            </span>
                                        </div>

                                        <ol class="route route--steps" role="list">
                                        @forelse($version->steps as $step)
                                            <li>
                                                <div>
                                                    <strong>{{ $step->title }}</strong>
                                                    <span class="badge">{{ $stepTypeLabels[$step->step_type] ?? str($step->step_type)->headline() }}</span>
                                                    @if($step->is_gate)<span class="badge badge-pending" title="Must be approved before the official permit can be issued">Gate</span>@endif
                                                    @unless($step->is_required)<span class="badge">Conditional</span>@endunless
                                                </div>
                                                @if($step->description)<p>{{ $step->description }}</p>@endif
                                                <span>Reviewer: {{ $roleLabels[$step->condition_config['assigned_role'] ?? ''] ?? str($step->condition_config['assigned_role'] ?? 'Any reviewer')->headline() }}. Scope: {{ $scopeLabels[$step->condition_config['assigned_scope'] ?? ''] ?? str($step->condition_config['assigned_scope'] ?? 'organization')->headline() }}.</span>
                                                @if(! empty($step->condition_config['organization_types']))
                                                    <span>Applies to: {{ collect($step->condition_config['organization_types'])->map(fn ($type) => \App\Services\OrganizationManagementService::typeLabel($type))->join(', ', ' and ') }}</span>
                                                @endif
                                                @if($step->prerequisiteSteps->isNotEmpty())
                                                    <span>Must be signed off first: {{ $step->prerequisiteSteps->map(fn ($prereq) => $prereq->title ?: str($prereq->step_key)->headline())->join(', ', ' and ') }}</span>
                                                @else
                                                    <span>Starts immediately upon proposal submission</span>
                                                @endif
                                                <span class="step-key">ID: {{ $step->step_key }}</span>
                                            </li>
                                        @empty
                                            <li>No approval steps added to this version yet.</li>
                                        @endforelse
                                    </ol>
                                </div>

                                {{-- Targeting & Applicability Rules --}}
                                    <div>
                                        <h4 class="text-xs font-bold text-(--color-text-tertiary)">
                                            Who uses this approval route ({{ $version->applicabilityRules->count() }} matching {{ $version->applicabilityRules->count() === 1 ? 'rule' : 'rules' }})
                                        </h4>
                                        <div class="workflow-rules-grid">
                                            @forelse($version->applicabilityRules as $rule)
                                                <div class="workflow-rule-card {{ $rule->is_default ? 'is-fallback' : '' }}">
                                                    <div class="workflow-rule-header">
                                                        <span class="inline-flex items-center gap-1.5">
                                                            <span class="workflow-priority-badge">
                                                                {{ $rule->is_default ? 'Default approval route' : 'Priority level ' . $rule->priority }}
                                                            </span>
                                                            @if($rule->is_default)
                                                                <x-help-tip text="This rule applies when no specific matching rule fits the proposal." label="About the default rule" />
                                                            @endif
                                                        </span>
                                                        <span class="text-2xs font-bold {{ $rule->status === 'active' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500' }}">
                                                            {{ $rule->status === 'active' ? 'Active' : 'Inactive' }}
                                                        </span>
                                                    </div>

                                                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                                        @if($rule->organization_type)
                                                            <span class="workflow-chip">Student group: {{ \App\Services\OrganizationManagementService::typeLabel($rule->organization_type) }}</span>
                                                        @endif
                                                        @if($rule->college)
                                                            <span class="workflow-chip">College: {{ $rule->college->code }}</span>
                                                        @endif
                                                        @if($rule->event_domain)
                                                            <span class="workflow-chip">Scope: {{ [
                                                                'student_affairs' => 'Student affairs & campus life',
                                                                'academic_unit' => 'Academic & departmental',
                                                                'academic_records' => 'Academic records',
                                                                'hr' => 'Faculty / staff',
                                                            ][$rule->event_domain] ?? str($rule->event_domain)->headline() }}</span>
                                                        @endif
                                                        @if($rule->location_type)
                                                            <span class="workflow-chip">Venue: {{ [
                                                                'on-campus' => 'On-Campus',
                                                                'off-campus' => 'Off-Campus',
                                                                'online' => 'Online / virtual',
                                                            ][$rule->location_type] ?? str($rule->location_type)->headline() }}</span>
                                                        @endif
                                                        @if($rule->activity_category)
                                                            <span class="workflow-chip">Activity: {{ str($rule->activity_category)->headline() }}</span>
                                                        @endif
                                                        @if(!$rule->organization_type && !$rule->college && !$rule->event_domain && !$rule->location_type && !$rule->activity_category && !$rule->is_default)
                                                            <span class="workflow-chip">Applies to all student event proposals</span>
                                                        @endif
                                                    </div>

                                                    @if($rule->effective_start || $rule->effective_end)
                                                        <p class="text-2xs text-(--color-text-tertiary) mt-1.5">
                                                            Active dates: {{ $rule->effective_start?->format('M d, Y') ?? 'Immediate' }} &ndash; {{ $rule->effective_end?->format('M d, Y') ?? 'Ongoing' }}
                                                        </p>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="col-span-2 p-4 text-center rounded-lg border border-dashed border-(--color-border) text-xs text-(--color-text-secondary)">
                                                    No specific matching rules set. This workflow will only be used if manually assigned.
                                                </div>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                </article>
            @empty
                <div class="card empty-state py-8">
                    <p class="empty-state-title">No approval routes yet</p>
                    <p class="empty-state-description">Create your first approval route to set up review steps and permissions for student activity proposals.</p>
                    <button type="button" data-modal-open="create-template-modal" class="btn btn-secondary mt-4">Create your first approval route</button>
                </div>
            @endforelse
            @if($templates->isNotEmpty())
                <div class="card empty-state py-8" x-show="!Object.values(templateFilters).some(template => matchesFilter(template))" x-cloak>
                    <p class="empty-state-title">No approval routes on this page match the filters</p>
                    <button type="button" class="btn btn-secondary mt-2" @click="searchQuery = ''; statusFilter = 'all'">Clear filters</button>
                </div>
            @endif
        </section>

        @if($templates->hasPages())
            <div class="pt-4 border-t border-(--color-border)" x-ref="pagination">
                {{ $templates->appends($listFilters)->links() }}
            </div>
        @endif
    </div>

    {{-- Create Template Modal Dialog --}}
    <x-modal id="create-template-modal"
             title="Create route draft"
             size="lg"
             class="modal-lg max-h-[calc(100dvh-2rem)]! [animation:none]!"
             body-class="flex! flex-col min-h-0 p-0! overflow-hidden!"
             x-data
             x-on:close="$el.querySelector('[data-workflow-builder]').dispatchEvent(new Event('workflow-reset'))"
             :open-on-load="$createHasErrors"
             :form="[
                 'action' => route('dashboard.proposal-process-templates.store'),
                 'novalidate' => true,
                 'class' => 'min-h-0! max-h-[calc(100dvh-2rem)]!',
             ]">
        <x-error-summary class="m-4 shrink-0" id="error-summary-create-template" :when="$createHasErrors" />
        <input type="hidden" name="workflow_form" value="create">
        @include('dashboard.proposal-process-templates.partials.template-version-form', [
            'showFormErrors' => $createHasErrors,
            'useStarterRules' => ! $createHasErrors,
            'templateName' => $createHasErrors ? old('template_name') : '',
            'templateDescription' => $createHasErrors ? old('template_description') : '',
            'summary' => $createHasErrors ? old('summary') : 'Initial draft version',
            'steps' => $createHasErrors ? old('steps', []) : [],
            'rules' => $createHasErrors ? old('rules', []) : [],
            'stepTypes' => $stepTypes,
            'organizationTypes' => $organizationTypes,
            'colleges' => $colleges,
            'submitLabel' => 'Create route draft',
            'formId' => 'create_modal',
        ])
    </x-modal>

    {{-- Workflow Guide Modal --}}
    <x-modal id="workflow-help-modal"
             title="How event approvals work"
             size="lg"
             body-class="space-y-4 text-xs text-(--color-text-secondary) leading-relaxed">
        <div class="rounded-lg bg-(--color-surface-raised) p-3.5 border border-(--color-border)">
            <h4 class="font-bold text-(--color-text-primary) text-sm mb-1">1. Locked Versions Protect Ongoing Events</h4>
            <p>Once you publish an approval route, it becomes locked so its steps cannot accidentally change mid-review. This guarantees that student proposals already being evaluated stay on track. If you ever need to change the steps, simply click "New draft from version" to create an updated version.</p>
        </div>

        <div class="rounded-lg bg-(--color-surface-raised) p-3.5 border border-(--color-border)">
            <h4 class="font-bold text-(--color-text-primary) text-sm mb-1">2. Clear Step-by-Step Approval Flow</h4>
            <p>Each office reviews the proposal in order. You can set up dependencies so later reviewers (such as the College Dean or Security Office) are only notified after earlier reviewers (like the faculty adviser) have given their approval.</p>
        </div>

        <div class="rounded-lg bg-(--color-surface-raised) p-3.5 border border-(--color-border)">
            <h4 class="font-bold text-(--color-text-primary) text-sm mb-1">3. Automatic Matching for Every Event</h4>
            <p>When a student organization submits an event proposal, the system automatically finds the right approval route based on their group type, college, and event location. If no specialized rule applies, Eventia uses the default approval route.</p>
        </div>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn btn-secondary">Close</button>
        </x-slot:footer>
    </x-modal>
</x-layouts.app>
