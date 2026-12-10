<div class="card admin-access-table-card overflow-hidden">
    <form wire:submit.prevent="$refresh" class="p-4 border-b border-(--color-border) bg-(--color-surface-raised)">
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
            <div class="sm:col-span-2">
                <label for="org-search" class="sr-only">Search organizations</label>
                <input type="search"
                       id="org-search"
                       wire:model.live.debounce.400ms="orgSearch"
                       placeholder="Search organization name or acronym"
                       class="form-input">
            </div>
            <div>
                <label for="org-type" class="sr-only">Organization type</label>
                <select id="org-type" wire:model.live="orgType" class="form-input form-select">
                    <option value="">All types</option>
                    <option value="usg">USG</option>
                    <option value="lsg">LSG</option>
                    <option value="society">Society</option>
                    <option value="non_academic_org">Non-academic organization</option>
                    <option value="academic_unit">Academic Unit</option>
                    <option value="administrative_office">Administrative Office</option>
                </select>
            </div>
            <div>
                <label for="org-status" class="sr-only">Organization status</label>
                <select id="org-status" wire:model.live="orgStatus" class="form-input form-select">
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
            <p class="text-xs text-(--color-text-tertiary) font-data">
                Showing {{ $organizations->firstItem() ?? 0 }}-{{ $organizations->lastItem() ?? 0 }} of {{ $organizations->total() }}
            </p>
            <div class="flex items-center gap-2">
                @if($orgSearch !== '' || $orgType !== '' || $orgStatus !== '')
                    <button type="button" wire:click="clearOrgFilters" class="btn btn-secondary btn-sm">Clear filters</button>
                @endif
                <span class="loading-note" wire:loading.delay role="status">Updating</span>
            </div>
        </div>
    </form>

    <div class="admin-access-record-list">
        @forelse($organizations as $organization)
            <article class="admin-access-record-row" wire:key="org-row-{{ $organization->id }}">
                <div class="admin-access-record-main">
                    <div class="admin-access-entity">
                        <x-organization-mark :organization="$organization" class="admin-access-entity-mark" />
                        <span class="min-w-0">
                            <a class="block font-medium text-link truncate" href="{{ route('dashboard.organizations.show', $organization) }}">{{ $organization->name }}</a>
                            <span class="block text-xs text-(--color-text-secondary) font-data truncate">{{ $organization->acronym }}</span>
                        </span>
                    </div>
                    <div class="admin-access-record-meta">
                        <span class="admin-access-meta-text">{{ in_array($organization->type, ['usg', 'lsg'], true) ? strtoupper($organization->type) : str($organization->type)->headline() }}, {{ $organization->college?->code ?? 'University-wide' }}</span>

                        <span class="badge badge-{{ $organization->status === 'active' ? 'approved' : 'rejected' }}">{{ ucfirst($organization->status) }}</span>
                        @if($rosterStatuses[$organization->id])
                            <span class="admin-access-meta-text">Roster {{ str($rosterStatuses[$organization->id])->headline()->lower() }}</span>
                        @endif
                    </div>
                </div>
                <div class="admin-access-record-detail">
                    @if(in_array($organization->type, ['society', 'non_academic_org'], true))
                        <span class="admin-access-detail-label">Programs</span>
                        <span class="admin-access-muted-line">{{ $organization->programs->pluck('code')->take(5)->join(', ') ?: 'None linked' }}</span>
                    @else
                        <span class="admin-access-detail-label">Scope</span>
                        <span>{{ $organization->college?->name ?? 'University-wide governance' }}</span>
                    @endif
                </div>
                <div class="admin-access-record-actions">
                    <button type="button"
                            wire:click="editOrganization('{{ $organization->id }}')"
                            wire:loading.attr="disabled"
                            wire:target="editOrganization('{{ $organization->id }}')"
                            aria-label="Edit {{ $organization->acronym }}"
                            class="btn btn-secondary btn-sm">Edit</button>
                </div>
            </article>
        @empty
            <div class="empty-state py-8">
                <p class="empty-state-title">No organizations found</p>
                <p class="empty-state-description">Adjust the filters or create a new official organization.</p>
            </div>
        @endforelse
    </div>

    @if($organizations->hasPages())
        <div class="card-footer">{{ $organizations->links() }}</div>
    @endif

    {{-- One edit dialog, filled for the organization chosen in the list (P2-06). --}}
    @if($editingOrganization)
        @php
            $editHasErrors = session('org_edit_error_id') === $editingOrganization->id;
            $editValue = fn (string $field) => $editHasErrors ? old($field, $editingOrganization->{$field}) : $editingOrganization->{$field};
        @endphp
        <x-modal class="access-workspace-modal" id="edit-org-modal"
                 kicker="Edit organization"
                 :title="$editingOrganization->acronym"
                 :subtitle="$editingOrganization->name"
                 :open-on-load="$editHasErrors"
                 :form="['action' => route('dashboard.organizations.update', $editingOrganization), 'method' => 'PUT', 'enctype' => 'multipart/form-data']"
                 wire:key="edit-org-modal-{{ $editingOrganization->id }}">
            <div class="space-y-4" x-data="organizationForm({
                     colleges: @js($collegePrograms),
                     type: @js($editingOrganization->type),
                     collegeId: @js($editingOrganization->college_id),
                     departmentId: @js($editHasErrors ? old('department_id') : $editingOrganization->department_id),
                     programIds: @js($editHasErrors ? old('program_ids', []) : $editingOrganization->programs->pluck('id')->values()),
                     existingProgramIds: @js($editingOrganization->programs->pluck('id')->values()),
                     existingDepartmentId: @js($editingOrganization->department_id),
                 })">
            <x-error-summary id="error-summary-edit-org" bag="organization" title="Organization was not updated." :when="$editHasErrors" />
            <input type="hidden" name="type" value="{{ $editingOrganization->type }}">
            @if($editingOrganization->college_id)
                <input type="hidden" name="college_id" value="{{ $editingOrganization->college_id }}">
            @endif
            <div>
                <label class="form-label" for="edit-org-name">Name</label>
                <input id="edit-org-name" type="text" name="name" value="{{ $editValue('name') }}" class="form-input {{ $editHasErrors && $errors->organization->has('name') ? 'form-input-error' : '' }}" required>
                @if($editHasErrors)
                    @error('name', 'organization') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>
            <div>
                <label class="form-label" for="edit-org-acronym">Acronym</label>
                <input id="edit-org-acronym" type="text" name="acronym" value="{{ $editValue('acronym') }}" class="form-input {{ $editHasErrors && $errors->organization->has('acronym') ? 'form-input-error' : '' }}" required>
                @if($editHasErrors)
                    @error('acronym', 'organization') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>
            <div>
                <label class="form-label" for="edit-org-status">Status</label>
                <select id="edit-org-status" name="status" class="form-input form-select {{ $editHasErrors && $errors->organization->has('status') ? 'form-input-error' : '' }}" required>
                    <option value="active" @selected($editValue('status') === 'active')>Active</option>
                    <option value="inactive" @selected($editValue('status') === 'inactive')>Inactive</option>
                </select>
                @if($editHasErrors)
                    @error('status', 'organization') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>
            @include('dashboard.admin-users.partials.organization-coverage', [
                'fieldPrefix' => 'edit-org',
                'showCoverageErrors' => $editHasErrors,
            ])
            <div>
                <label class="form-label" for="edit-org-logo">Logo <span class="text-(--color-text-tertiary)">(optional)</span></label>
                <input id="edit-org-logo" type="file" name="logo" accept="image/*" class="form-input {{ $editHasErrors && $errors->organization->has('logo') ? 'form-input-error' : '' }}">
                @if($editHasErrors)
                    @error('logo', 'organization') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>
            </div>
            <x-slot:footer>
                <button type="button" data-modal-close class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
