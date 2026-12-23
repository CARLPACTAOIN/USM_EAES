@php
    $roleMeta = [
        'USG Admin' => [
            'short' => 'USG',
            'desc' => 'University Student Government organization scope.',
            'icon' => 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z',
        ],
        'LSG Admin' => [
            'short' => 'LSG',
            'desc' => 'College Local Student Government scope.',
            'icon' => 'M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6M4.5 10.5V21h15V10.5',
        ],
        'Society Admin' => [
            'short' => 'Society',
            'desc' => 'Official student or non-academic organization scope.',
            'icon' => 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z',
        ],
        'Academic Unit Admin' => [
            'short' => 'Academic',
            'desc' => 'College academic unit PPA and scanner scope.',
            'icon' => 'M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6M4.5 10.5V21h15V10.5',
        ],
        'Office Event Admin' => [
            'short' => 'Office',
            'desc' => 'Administrative office event organizer scope.',
            'icon' => 'M3.75 21h16.5M4.5 3h15l-.75 18H5.25L4.5 3zm4.5 4.5h6m-6 3h6m-6 3h6',
        ],
        'Venue Custodian' => [
            'short' => 'Custodian',
            'desc' => 'Review assigned venues; link the account to venues in the catalog.',
            'icon' => 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6',
        ],
    ];
@endphp

<div class="contents" x-data="adminAssignmentForm({
            searchUrl: @js(route('dashboard.admin-users.search')),
            organizations: @js($assignmentOrganizations),
            colleges: @js($assignmentColleges),
            schoolYears: @js($schoolYears->mapWithKeys(fn ($year) => [
                $year->label => ['start' => $year->authorityStartsOn()->toDateString(), 'end' => $year->ends_on->toDateString()],
            ])),
            defaultYear: @js($currentAy),
            academicYear: @js(old('academic_year', $currentAy)),
            termStart: @js(old('term_start')),
            termEnd: @js(old('term_end')),
            oldRole: @js(old('role', '')),
            oldCollegeId: @js(old('college_id', '')),
            oldOrganizationId: @js(old('organization_id', '')),
            oldEmail: @js(old('email', '')),
            oldStudentId: @js(old('student_id_number', '')),
            oldName: @js(old('name', '')),
            oldPersonQuery: @js(old('person_query', '')),
        })"
     x-on:assignment-mode.window="setAssignmentMode($event.detail)">
    <x-modal class="access-workspace-modal" id="assign-admin-modal"
             title="Assign admin"
             subtitle="Select a person, role, scope, and term."
             size="lg"
             close-label="Close assignment modal"
             body-class=""
             :open-on-load="$errors->getBag('default')->any() && !old('override_form')"
             :form="['action' => route('dashboard.admin-users.create'), 'x-on:submit' => 'prepareSubmit()']">
        <x-error-summary title="Assignment was not activated." :when="!old('override_form')" />

        {{-- 1. Person --}}
        <section class="assign-section">
            <h3 class="assign-section-title">Person</h3>

            @php
                $oldPerson = (old('email') || old('student_id_number')) ? [
                    'id' => null,
                    'name' => old('name') ?: null,
                    'email' => old('email', ''),
                    'student_id_number' => old('student_id_number') ?: null,
                    'detail' => old('student_id_number') ?: null,
                ] : null;
            @endphp
            <x-person-picker id="assign-admin-person"
                             x-show="accountMode === 'search'"
                             :endpoint="route('dashboard.admin-users.search')"
                             label="Search by name, email, or student ID"
                             label-class="assign-picker-label"
                             placeholder="Search people"
                             query-name="person_query"
                             :query="old('person_query', '')"
                             :selected="$oldPerson"
                             :invalid="$errors->has('email') || $errors->has('student_id_number')"
                             x-on:person-selected="selectUser($event.detail)"
                             x-on:person-cleared="clearUser()" />

            <div x-show="accountMode === 'search'">
                <input type="hidden" name="email" x-model="email">
                <input type="hidden" name="student_id_number" x-model="studentId">
                <input type="hidden" name="name" x-model="name">
            </div>

            <div class="flex flex-wrap items-center gap-3 mt-3" x-show="!userLocked">
                <button type="button"
                        @click="setAccountMode('new')"
                        class="text-sm font-medium text-(--color-accent) hover:underline cursor-pointer"
                        x-show="accountMode === 'search'">
                    Create new staff account instead
                </button>
                <button type="button"
                        @click="setAccountMode('search')"
                        class="text-sm font-medium text-(--color-text-secondary) hover:text-(--color-text-primary) cursor-pointer"
                        x-show="accountMode === 'new'"
                        x-cloak>
                    Back to search
                </button>
            </div>

            <div x-show="accountMode === 'new' && !userLocked"
                 x-transition.opacity.duration.150ms
                 x-cloak
                 class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4 pt-4 border-t border-(--color-border)">
                <div>
                    <label for="admin-email-visible" class="form-label">USM email <span class="text-(--color-destructive)">*</span></label>
                    <input type="email"
                           id="admin-email-visible"
                           name="email"
                           x-model="email"
                           class="form-input @error('email') form-input-error @enderror"
                           :required="accountMode === 'new'">
                    @error('email') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="admin-name-visible" class="form-label">Full name</label>
                    <input type="text" id="admin-name-visible" name="name" x-model="name" class="form-input @error('name') form-input-error @enderror">
                    @error('name') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="admin-password" class="form-label">Password</label>
                    <input type="password" name="password" id="admin-password" class="form-input max-w-md @error('password') form-input-error @enderror" placeholder="Required for new staff accounts">
                    @error('password') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
            @error('student_id_number') <p class="form-error mt-2">{{ $message }}</p> @enderror
        </section>

        {{-- 2. Role & scope --}}
        <section class="assign-section">
            <h3 class="assign-section-title">Role and scope</h3>

            <div class="space-y-5">
                <div>
                    <fieldset class="choice-list">
                        <legend class="form-label">Role</legend>
                        @foreach($adminRoles as $roleOption)
                            @php $meta = $roleMeta[$roleOption] ?? ['short' => $roleOption, 'desc' => '', 'icon' => 'M12 4v16m8-8H4']; @endphp
                            <label for="assign-role-{{ \Illuminate\Support\Str::slug($roleOption) }}"
                                   x-show="(role === 'Venue Custodian') === @js($roleOption === 'Venue Custodian')">
                                <input id="assign-role-{{ \Illuminate\Support\Str::slug($roleOption) }}" type="radio"
                                       name="role"
                                       value="{{ $roleOption }}"
                                       x-model="role"
                                       :disabled="(role === 'Venue Custodian') !== @js($roleOption === 'Venue Custodian')"
                                       @change="syncRole()"
                                       @checked(old('role') === $roleOption)>
                                <span class="min-w-0">
                                    <strong>{{ $meta['short'] }}</strong>
                                    <small>{{ $meta['desc'] }}</small>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    @error('role') <p class="form-error mt-2">{{ $message }}</p> @enderror
                </div>

                <div>
                    <div class="space-y-4" x-show="role && role !== 'Venue Custodian'" x-cloak>
                        <p class="text-sm font-medium text-(--color-text-primary)" x-text="scopeSummary()"></p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div x-show="roleUsesCollege()" x-cloak>
                                <label for="admin-college" class="form-label">College</label>
                                <select name="college_id"
                                        id="admin-college"
                                        data-searchable
                                        x-model="collegeId"
                                        @change="syncCollege()"
                                        class="form-input form-select @error('college_id') form-input-error @enderror">
                                    <option value="">Select college</option>
                                    <template x-for="college in colleges" :key="college.id">
                                        <option :value="college.id" x-text="`${college.code} — ${college.name}`"></option>
                                    </template>
                                </select>
                                @error('college_id') <p class="form-error">{{ $message }}</p> @enderror
                            </div>

                            <div x-show="roleUsesOrganization()" x-cloak>
                                <label for="admin-org" class="form-label">Organization</label>
                                <select name="organization_id"
                                        id="admin-org"
                                        data-searchable
                                        x-model="organizationId"
                                        @change="chooseOrganization()"
                                        :disabled="roleUsesCollege() && !collegeId"
                                        class="form-input form-select @error('organization_id') form-input-error @enderror">
                                    <option value="" x-text="organizationPlaceholder()"></option>
                                    <template x-for="org in filteredOrganizations()" :key="org.id">
                                        <option :value="org.id" x-text="`${org.acronym} — ${org.name}`"></option>
                                    </template>
                                </select>
                                @error('organization_id') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <p class="text-xs text-(--color-text-tertiary)" x-show="role === 'USG Admin'" x-cloak>
                            USG scope resolves to the active USG organization when left blank.
                        </p>
                        <p class="text-xs text-(--color-text-tertiary)" x-show="role === 'LSG Admin'" x-cloak>
                            LSG scope resolves from the selected college when organization is left blank.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. Term --}}
        <section class="assign-section" x-show="role" x-transition.opacity.duration.150ms x-cloak>
            <h3 class="assign-section-title">Term</h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <template x-if="role === 'Venue Custodian'">
                        <div>
                            <label for="custodian-school-year" class="form-label">School Year</label>
                            <select name="academic_year" id="custodian-school-year" x-model="academicYear"
                                    @change="setCustodianTerm()" required
                                    class="form-input form-select @error('academic_year') form-input-error @enderror">
                                <option value="">Select a School Year</option>
                                @foreach($schoolYears as $year)
                                    <option value="{{ $year->label }}">{{ $year->label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </template>
                    <template x-if="role !== 'Venue Custodian'">
                        <div>
                            <label for="academic-year" class="form-label">Academic year</label>
                            <input type="text" name="academic_year" id="academic-year" x-model="academicYear"
                                   value="{{ old('academic_year', $currentAy) }}" class="form-input @error('academic_year') form-input-error @enderror">
                        </div>
                    </template>
                    @error('academic_year') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="position-title" class="form-label">Position title</label>
                    <input type="text" name="position_title" id="position-title" value="{{ old('position_title') }}" :placeholder="role === 'Venue Custodian' ? 'e.g. Facilities Officer' : 'e.g. President'" placeholder="e.g. President" class="form-input @error('position_title') form-input-error @enderror">
                    @error('position_title') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="term-start" class="form-label">Term start</label>
                    <input type="date" name="term_start" id="term-start" x-model="termStart" :min="custodianYear()?.start" :max="custodianYear()?.end" value="{{ old('term_start') }}" class="form-input @error('term_start') form-input-error @enderror">
                    @error('term_start') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="term-end" class="form-label">Term end</label>
                    <input type="date" name="term_end" id="term-end" x-model="termEnd" :min="custodianYear()?.start" :max="custodianYear()?.end" value="{{ old('term_end') }}" class="form-input @error('term_end') form-input-error @enderror">
                    @error('term_end') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <label for="assign-primary-admin" x-show="role !== 'Venue Custodian'" class="inline-flex items-center gap-2.5 mt-4 text-sm text-(--color-text-secondary) cursor-pointer">
                <input type="hidden" name="is_primary_admin" value="0">
                <input id="assign-primary-admin" type="checkbox" name="is_primary_admin" value="1" class="rounded border-(--color-border) text-(--color-accent) focus:ring-(--color-accent)" @checked(old('is_primary_admin', '1') === '1' || old('is_primary_admin') === true)>
                Primary admin for this role and scope in the selected academic year
            </label>
            @error('is_primary_admin') <p class="form-error mt-2">{{ $message }}</p> @enderror
            <p class="admin-access-assign-hint mt-4">Revoking or expiring an assignment later removes the admin access only. The person's student profile and memberships stay.</p>
        </section>

        <x-slot:footer>
            <button type="button" data-modal-close class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary btn-lg shrink-0" :disabled="!role">
                Activate assignment
            </button>
        </x-slot:footer>
    </x-modal>
</div>
