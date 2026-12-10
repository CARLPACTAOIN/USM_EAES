<x-layouts.app :title="'Access and appointments — Eventia'">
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

    @endphp

    <div class="admin-access-page">
        <x-page-header title="Access and appointments" description="Assign, review, and revoke Eventia access and approval roles." />

        <x-ledger :items="[
            ['label' => 'Active assignments', 'value' => $stats['active_assignments']],
            ['label' => 'Active overrides', 'value' => $stats['active_overrides'], 'attention' => true],
        ]" />

        <x-error-summary bag="osa" title="OSA access was not revoked." :when="!old('osa_appointment_form') && !$errors->osa->hasAny(['osa_user_id', 'osa_email'])" />
        <x-error-summary bag="appointment" title="Appointment was not revoked." :when="$errors->appointment->has('reason')" />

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
        ])
    </div>

    {{-- OSA authority override modal --}}
    <x-modal class="access-workspace-modal" id="authority-override-modal"
             title="New override"
             body-class="space-y-5"
             :form="['action' => route('dashboard.osa-authority-overrides.store')]"
             :open-on-load="old('override_form') && $errors->getBag('default')->any()">
        <x-error-summary id="error-summary-override" title="Override was not recorded." :when="(bool) old('override_form')" />
        <input type="hidden" name="override_form" value="1">
        <div class="space-y-5"
             x-data="{
                     action: @js(old('action', 'grant')),
                 }">
            <fieldset class="choice-list">
                <legend class="form-label">What needs to change?</legend>
                @foreach([
                    'grant' => ['Grant a role', 'Assign a role in a scope that has no active primary admin.'],
                    'replace' => ['Replace the current admin', 'Revoke the active primary admin in the scope and install another person.'],
                    'lock' => ['Lock the roster', 'Record a roster lock for an organization and school year.'],
                    'revoke' => ['Revoke an assignment', 'End one active assignment now.'],
                ] as $actionValue => [$actionLabel, $actionHelp])
                    <label for="override-action-{{ $actionValue }}"><input id="override-action-{{ $actionValue }}" type="radio" name="action" value="{{ $actionValue }}" x-model="action" required><span><strong>{{ $actionLabel }}</strong><small>{{ $actionHelp }}</small></span></label>
                @endforeach
                @error('action') <p class="form-error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset x-show="action === 'revoke'" x-cloak :disabled="action !== 'revoke'">
                <label class="form-label" for="override-assignment">Assignment to revoke</label>
                <select data-searchable id="override-assignment" name="assignment_id" class="form-input form-select @error('assignment_id') form-input-error @enderror" required>
                    <option value="">Select an active assignment</option>
                    @foreach($overrideAssignments as $assignment)
                        <option value="{{ $assignment->id }}" @selected(old('assignment_id') === $assignment->id)>{{ $assignment->user?->name }}, {{ $assignment->role_name }}{{ $assignment->organization ? ', '.$assignment->organization->acronym : '' }}</option>
                    @endforeach
                </select>
                @error('assignment_id') <p class="form-error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="space-y-4" x-show="['grant', 'replace'].includes(action)" :disabled="!['grant', 'replace'].includes(action)">
                <div>
                    <x-person-picker id="override-person"
                                     :endpoint="route('dashboard.admin-users.search')"
                                     label="Person"
                                     label-class="form-label"
                                     name="target_user_id"
                                     :selected="$overridePerson"
                                     :invalid="$errors->has('target_user_id')" />
                    @error('target_user_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label" for="override-role">Role</label>
                    <select id="override-role" name="role_name" class="form-input form-select @error('role_name') form-input-error @enderror" required>
                        <option value="">Select role</option>
                        @foreach($assignableRoles as $roleName)
                            <option value="{{ $roleName }}" @selected(old('role_name') === $roleName)>{{ $roleName }}</option>
                        @endforeach
                    </select>
                    @error('role_name') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            <fieldset class="space-y-4" x-show="action !== 'revoke'" :disabled="action === 'revoke'">
                <div>
                    <label class="form-label" for="override-organization">Organization</label>
                    <select data-searchable id="override-organization" name="organization_id" class="form-input form-select @error('organization_id') form-input-error @enderror" required>
                        <option value="">Select organization</option>
                    @foreach($activeOrganizations as $organization)
                        <option value="{{ $organization->id }}" @selected(old('organization_id') === $organization->id)>{{ $organization->acronym }} - {{ $organization->name }}</option>
                    @endforeach
                </select>
                @error('organization_id') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="override-college-scope">College scope</label>
                    <select data-searchable id="override-college-scope" name="college_id" class="form-input form-select @error('college_id') form-input-error @enderror">
                        <option value="">None or organization-derived</option>
                        @foreach($colleges as $college)
                            <option value="{{ $college->id }}" @selected(old('college_id') === $college->id)>{{ $college->code }} - {{ $college->name }}</option>
                        @endforeach
                    </select>
                    @error('college_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label" for="override-school-year">School year</label>
                    <select id="override-school-year" name="school_year_id" class="form-input form-select @error('school_year_id') form-input-error @enderror">
                        <option value="">None</option>
                        @foreach($schoolYears as $schoolYear)
                            <option value="{{ $schoolYear->id }}" @selected(old('school_year_id') === $schoolYear->id)>{{ $schoolYear->label }} - {{ ucfirst($schoolYear->status) }}</option>
                        @endforeach
                    </select>
                    @error('school_year_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="form-label" for="override-academic-year">Academic year</label>
                    <input id="override-academic-year" type="text" name="academic_year" value="{{ old('academic_year', $currentAy) }}" class="form-input @error('academic_year') form-input-error @enderror">
                    @error('academic_year') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label" for="override-term-start">Term start</label>
                    <input id="override-term-start" type="date" name="term_start" value="{{ old('term_start') }}" class="form-input @error('term_start') form-input-error @enderror">
                    @error('term_start') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label" for="override-term-end">Term end</label>
                    <input id="override-term-end" type="date" name="term_end" value="{{ old('term_end') }}" class="form-input @error('term_end') form-input-error @enderror">
                    @error('term_end') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div x-show="['grant', 'replace'].includes(action)">
                <label class="form-label" for="override-position-title">Position title</label>
                <input id="override-position-title" type="text" name="position_title" value="{{ old('position_title') }}" class="form-input @error('position_title') form-input-error @enderror" placeholder="Emergency acting president, locked roster, dispute correction">
                @error('position_title') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            </fieldset>

            <div>
                <label class="form-label" for="override-reason">Reason</label>
                <textarea id="override-reason" name="reason" rows="4" minlength="15" class="form-input @error('reason') form-input-error @enderror" required>{{ old('reason') }}</textarea>
                @error('reason') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Record override</button>
        </x-slot:footer>
    </x-modal>
</x-layouts.app>
