<x-layouts.app :title="'Admin Access - Eventia'">
    @php
        $assignmentOrganizations = $activeOrganizations->map(fn ($org) => [
            'id' => $org->id,
            'name' => $org->name,
            'acronym' => $org->acronym,
            'type' => $org->type,
            'college_id' => $org->college_id,
            'college_code' => $org->college?->code,
        ])->values();

        $assignmentColleges = $colleges->map(fn ($college) => [
            'id' => $college->id,
            'code' => $college->code,
            'name' => $college->name,
        ])->values();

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
        <x-page-header title="Admin Access" description="Manage official organizations and term-bound admin authority from one controlled surface.">
            <x-slot:actions>
                <button type="button"
                        onclick="document.getElementById('assign-admin-modal')?.showModal()"
                        class="btn btn-primary cursor-pointer">
                    Assign Admin
                </button>
                <button type="button" onclick="document.getElementById('create-org-modal')?.showModal()" class="btn btn-secondary cursor-pointer">
                    New Organization
                </button>
                <button type="button"
                        onclick="document.getElementById('authority-override-modal')?.showModal()"
                        class="btn btn-ghost cursor-pointer">
                    OSA Override
                </button>
            </x-slot:actions>
        </x-page-header>

        <x-ledger :items="[
            ['label' => 'Active organizations', 'value' => $stats['active_organizations']],
            ['label' => 'Active assignments', 'value' => $stats['active_assignments']],
            ['label' => 'Active overrides', 'value' => $stats['active_overrides'], 'attention' => true],
        ]" />

        @include('dashboard.admin-users.partials.osa-staff')
        @include('dashboard.admin-users.partials.institutional-appointments')

        {{-- Assignment creation --}}
        @include('dashboard.admin-users.partials.assign-admin-form', [
            'assignmentOrganizations' => $assignmentOrganizations,
            'assignmentColleges' => $assignmentColleges,
            'adminRoles' => \App\Services\AdminAssignmentService::OSA_DIRECT_ASSIGNABLE_ROLES,
        ])

        @livewire('dashboard.admin-access-workspace', [
            'initialTab' => $activeTab,
            'collegePrograms' => $collegePrograms->toArray(),
        ])
    </div>

    {{-- Create organization modal --}}
    <dialog id="create-org-modal"
            class="proposal-modal modal-sm"
            aria-labelledby="create-org-modal-title"
            onclick="if (event.target === this) this.close()"
            x-data="organizationForm({
                colleges: @js($collegePrograms),
                type: @js(old('type', 'society')),
                collegeId: @js(old('college_id', '')),
                departmentId: @js(old('department_id', '')),
                programIds: @js(old('program_ids', [])),
            })">
        <form method="POST"
              action="{{ route('dashboard.organizations.store') }}"
              enctype="multipart/form-data"
              class="proposal-modal-form">
            @csrf
            <div class="proposal-modal-header">
                <div class="proposal-modal-title-row">
                    <div>
                        <h2 id="create-org-modal-title" class="proposal-modal-title">Create Organization</h2>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('create-org-modal').close()" class="btn-icon btn-ghost" aria-label="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="proposal-modal-body space-y-4">
                @include('dashboard.admin-users.partials.organization-fields')
            </div>
            <div class="proposal-modal-footer">
                <div class="proposal-footer-actions">
                    <button type="button" onclick="document.getElementById('create-org-modal').close()" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Organization</button>
                </div>
            </div>
        </form>
    </dialog>

    {{-- OSA authority override modal --}}
    <dialog id="authority-override-modal"
            class="proposal-modal modal-sm"
            aria-labelledby="authority-override-modal-title"
            onclick="if (event.target === this) this.close()">
        <form method="POST"
              action="{{ route('dashboard.osa-authority-overrides.store') }}"
              class="proposal-modal-form">
            @csrf
            <input type="hidden" name="override_form" value="1">
            <div class="proposal-modal-header">
                <div class="proposal-modal-title-row">
                    <div>
                        <h2 id="authority-override-modal-title" class="proposal-modal-title">Authority Override</h2>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('authority-override-modal').close()" class="btn-icon btn-ghost" aria-label="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="proposal-modal-body space-y-5"
                 x-data="{
                     action: @js(old('action', 'grant')),
                     query: '', people: [], person: @js($overridePerson), searched: false,
                     async search() {
                         if (this.query.trim().length < 2) { this.people = []; this.searched = false; return; }
                         const response = await fetch(@js(route('dashboard.admin-users.search')) + '?q=' + encodeURIComponent(this.query.trim()), { headers: { Accept: 'application/json' } });
                         this.people = response.ok ? await response.json() : [];
                         this.searched = true;
                     },
                 }">
                <fieldset class="choice-list">
                    <legend class="form-label">What needs to change?</legend>
                    @foreach([
                        'grant' => ['Grant authority', 'Give a person authority in a scope that has no active primary admin.'],
                        'replace' => ['Replace the current admin', 'Revoke the active primary admin in the scope and install another person.'],
                        'lock' => ['Lock the roster', 'Record a roster lock for an organization and school year.'],
                        'revoke' => ['Revoke an assignment', 'End one active assignment now.'],
                    ] as $actionValue => [$actionLabel, $actionHelp])
                        <label><input type="radio" name="action" value="{{ $actionValue }}" x-model="action" required><span><strong>{{ $actionLabel }}</strong><small>{{ $actionHelp }}</small></span></label>
                    @endforeach
                    @error('action') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset x-show="action === 'revoke'" x-cloak :disabled="action !== 'revoke'">
                    <label class="form-label" for="override-assignment">Assignment to revoke</label>
                    <select id="override-assignment" name="assignment_id" class="form-input form-select @error('assignment_id') form-input-error @enderror" required>
                        <option value="">Select an active assignment</option>
                        @foreach($overrideAssignments as $assignment)
                            <option value="{{ $assignment->id }}" @selected(old('assignment_id') === $assignment->id)>{{ $assignment->user?->name }}, {{ $assignment->role_name }}{{ $assignment->organization ? ', '.$assignment->organization->acronym : '' }}</option>
                        @endforeach
                    </select>
                    @error('assignment_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset class="space-y-4" x-show="['grant', 'replace'].includes(action)" :disabled="!['grant', 'replace'].includes(action)">
                    <div>
                        <label class="form-label" for="override-person">Person</label>
                        <input type="hidden" name="target_user_id" :value="person?.id ?? ''">
                        <div class="picked-person" x-show="person" x-cloak><span><strong x-text="person?.name"></strong><small x-text="person?.email"></small></span><button type="button" class="btn btn-ghost btn-sm" @click="person = null; $nextTick(() => $refs.person.focus())">Change</button></div>
                        <div x-show="!person">
                            <input id="override-person" x-ref="person" type="search" autocomplete="off" x-model="query" @input.debounce.300ms="search()" @keydown.enter.prevent class="form-input @error('target_user_id') form-input-error @enderror" placeholder="Search by name, email, or student ID">
                            <ul class="person-results" x-show="people.length" x-cloak>
                                <template x-for="result in people" :key="result.id"><li><button type="button" @click="person = result; people = []; query = ''"><strong x-text="result.name"></strong><small x-text="result.email"></small></button></li></template>
                            </ul>
                            <p class="form-hint" role="status" x-show="searched && !people.length && query" x-cloak>No account matches that search.</p>
                        </div>
                        @error('target_user_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="form-label" for="override-role">Role</label>
                        <select id="override-role" name="role_name" class="form-input form-select @error('role_name') form-input-error @enderror" required>
                            <option value="">Select role</option>
                            @foreach($assignableRoles as $roleName)
                                <option value="{{ $roleName }}" @selected(old('role_name') === $roleName)>{{ $roleName }}</option>
                            @endforeach
                        </select>
                        @error('role_name') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </fieldset>

                <fieldset class="space-y-4" x-show="action !== 'revoke'" :disabled="action === 'revoke'">
                    <div>
                        <label class="form-label" for="override-organization">Organization</label>
                        <select id="override-organization" name="organization_id" class="form-input form-select @error('organization_id') form-input-error @enderror" required>
                            <option value="">Select organization</option>
                        @foreach($activeOrganizations as $organization)
                            <option value="{{ $organization->id }}" @selected(old('organization_id') === $organization->id)>{{ $organization->acronym }} - {{ $organization->name }}</option>
                        @endforeach
                    </select>
                    @error('organization_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label" for="override-college-scope">College scope</label>
                        <select id="override-college-scope" name="college_id" class="form-input form-select @error('college_id') form-input-error @enderror">
                            <option value="">None or organization-derived</option>
                            @foreach($colleges as $college)
                                <option value="{{ $college->id }}" @selected(old('college_id') === $college->id)>{{ $college->code }} - {{ $college->name }}</option>
                            @endforeach
                        </select>
                        @error('college_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="form-label" for="override-school-year">School year</label>
                        <select id="override-school-year" name="school_year_id" class="form-input form-select @error('school_year_id') form-input-error @enderror">
                            <option value="">None</option>
                            @foreach($schoolYears as $schoolYear)
                                <option value="{{ $schoolYear->id }}" @selected(old('school_year_id') === $schoolYear->id)>{{ $schoolYear->label }} - {{ ucfirst($schoolYear->status) }}</option>
                            @endforeach
                        </select>
                        @error('school_year_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="form-label" for="override-academic-year">Academic year</label>
                        <input id="override-academic-year" type="text" name="academic_year" value="{{ old('academic_year', $currentAy) }}" class="form-input @error('academic_year') form-input-error @enderror">
                        @error('academic_year') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="form-label" for="override-term-start">Term start</label>
                        <input id="override-term-start" type="date" name="term_start" value="{{ old('term_start') }}" class="form-input @error('term_start') form-input-error @enderror">
                        @error('term_start') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="form-label" for="override-term-end">Term end</label>
                        <input id="override-term-end" type="date" name="term_end" value="{{ old('term_end') }}" class="form-input @error('term_end') form-input-error @enderror">
                        @error('term_end') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div x-show="['grant', 'replace'].includes(action)">
                    <label class="form-label" for="override-position-title">Position title</label>
                    <input id="override-position-title" type="text" name="position_title" value="{{ old('position_title') }}" class="form-input @error('position_title') form-input-error @enderror" placeholder="Emergency acting president, locked roster, dispute correction">
                    @error('position_title') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                </div>

                </fieldset>

                <div>
                    <label class="form-label" for="override-reason">Reason</label>
                    <textarea id="override-reason" name="reason" rows="4" minlength="15" class="form-input @error('reason') form-input-error @enderror" required>{{ old('reason') }}</textarea>
                    @error('reason') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="proposal-modal-footer">
                <div class="proposal-footer-actions">
                    <button type="button" onclick="document.getElementById('authority-override-modal').close()" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record Override</button>
                </div>
            </div>
        </form>
    </dialog>

    @if($errors->getBag('default')->any() || $errors->getBag('organization')->any())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                @if(old('override_form') && $errors->getBag('default')->any())
                    const authorityOverrideModal = document.getElementById('authority-override-modal');
                    if (authorityOverrideModal) {
                        if (authorityOverrideModal.open) authorityOverrideModal.close();
                        authorityOverrideModal.showModal();
                    }
                @elseif($errors->getBag('default')->any())
                    const assignAdminModal = document.getElementById('assign-admin-modal');
                    if (assignAdminModal) {
                        if (assignAdminModal.open) assignAdminModal.close();
                        assignAdminModal.showModal();
                    }
                @elseif($errors->getBag('organization')->any() && session('org_edit_error_id'))
                    const editOrgModal = document.getElementById('edit-org-{{ session('org_edit_error_id') }}');
                    if (editOrgModal && !editOrgModal.open) editOrgModal.showModal();
                @elseif($errors->getBag('organization')->any())
                    const createOrgModal = document.getElementById('create-org-modal');
                    if (createOrgModal && !createOrgModal.open) createOrgModal.showModal();
                @endif
            });
        </script>
    @endif
</x-layouts.app>
