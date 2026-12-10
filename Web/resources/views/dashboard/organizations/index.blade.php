<x-layouts.app title="Organizations — Eventia">
    @php
        $collegePrograms = $colleges->map(fn ($college) => [
            'id' => $college->id,
            'code' => $college->code,
            'departments' => $college->departments->map->only(['id', 'name', 'status'])->values(),
            'programs' => $college->programs->map(fn ($program) => [
                'id' => $program->id,
                'department_id' => $program->department_id,
                'status' => $program->status,
                'code' => $program->code,
                'name' => $program->name,
            ])->values(),
        ])->values();
    @endphp

    <div class="admin-access-page">
        <x-page-header title="Organizations" description="Search and maintain Eventia’s official organization records.">
            <x-slot:actions>
                <button type="button" data-modal-open="create-org-modal" class="btn btn-primary">New organization</button>
            </x-slot:actions>
        </x-page-header>

        @livewire('dashboard.organizations-registry', ['collegePrograms' => $collegePrograms->toArray()])
    </div>

    {{-- Create organization modal --}}
    <x-modal class="access-workspace-modal" id="create-org-modal"
             title="Create organization"
             :form="['action' => route('dashboard.organizations.store'), 'enctype' => 'multipart/form-data']"
             :open-on-load="$errors->getBag('organization')->any() && !session('org_edit_error_id')">
        <x-error-summary bag="organization" title="Organization was not created." :when="!session('org_edit_error_id')" />
        <div class="space-y-4" x-data="organizationForm({
            colleges: @js($collegePrograms),
            type: @js(old('type', 'society')),
            collegeId: @js(old('college_id', '')),
            departmentId: @js(old('department_id', '')),
            programIds: @js(old('program_ids', [])),
        })">
            @include('dashboard.admin-users.partials.organization-fields')
        </div>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Create organization</button>
        </x-slot:footer>
    </x-modal>

</x-layouts.app>
