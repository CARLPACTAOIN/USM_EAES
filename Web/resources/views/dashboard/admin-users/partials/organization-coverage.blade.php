    <div class="md:col-span-2" x-show="typeRequiresDepartment()" x-cloak>
        <label for="{{ $fieldPrefix }}-department" class="form-label">Department <span class="text-(--color-destructive)">*</span></label>
        <select id="{{ $fieldPrefix }}-department" name="department_id" x-model="departmentId" class="form-input form-select" :required="typeRequiresDepartment()" :disabled="!typeRequiresDepartment()">
            <option value="">Select department</option>
            <template x-for="department in availableDepartments()" :key="department.id">
                <option :value="department.id" x-text="department.name"></option>
            </template>
        </select>
        @if($showCoverageErrors)
            @error('department_id', 'organization') <p class="form-error" role="alert">{{ $message }}</p> @enderror
        @endif
    </div>
    <div class="md:col-span-2" x-show="typeUsesPrograms()" x-cloak>
        <div class="org-program-picker @error('program_ids', 'organization') org-program-picker-error @enderror">
            <div class="org-program-picker-head">
                <div>
                    <label id="{{ $fieldPrefix }}-programs-label" class="form-label">Covered Programs <span x-show="typeRequiresDepartment()" class="text-(--color-destructive)">(required)</span></label>
                    <p class="org-program-picker-help">Choose the academic programs represented by this organization.</p>
                </div>
                <span class="org-program-picker-count" x-text="`${selectedProgramCount()} selected`" aria-live="polite"></span>
            </div>

            <div class="org-program-picker-toolbar">
                <div class="org-program-picker-search">
                    <label for="{{ $fieldPrefix }}-program-search" class="sr-only">Search covered programs</label>
                    <svg aria-hidden="true" class="org-program-picker-search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 110-15 7.5 7.5 0 010 15z"/>
                    </svg>
                    <input id="{{ $fieldPrefix }}-program-search"
                           type="search"
                           x-model="programSearch"
                           class="org-program-picker-input"
                           placeholder="Search code or program name"
                           autocomplete="off">
                </div>
                <div class="org-program-picker-actions">
                    <button type="button" class="org-program-picker-action" @click="selectAllPrograms()" :disabled="availablePrograms().length === 0">Select all</button>
                    <button type="button" class="org-program-picker-action" @click="clearPrograms()" :disabled="selectedProgramCount() === 0">Clear</button>
                </div>
            </div>

            <input type="hidden" name="coverage_present" value="1" :disabled="!typeUsesPrograms()">
            <template x-for="id in programIds" :key="id">
                <input type="hidden" name="program_ids[]" :value="id">
            </template>
            <div class="org-program-picker-list" role="group" aria-labelledby="{{ $fieldPrefix }}-programs-label">
                <template x-for="program in filteredPrograms()" :key="program.id">
                    <label class="org-program-option" :class="{ 'is-selected': programIds.includes(String(program.id)) }">
                        <input type="checkbox"
                               :value="program.id"
                               x-model="programIds"
                               class="org-program-option-check">
                        <span class="org-program-option-main">
                            <span class="org-program-option-code" x-text="program.code"></span>
                            <span class="org-program-option-name" x-text="program.name"></span>
                        </span>
                    </label>
                </template>

                <div class="org-program-picker-empty" x-show="typeRequiresDepartment() && !departmentId">
                    Select a department to load available programs.
                </div>
                <div class="org-program-picker-empty" x-show="(!typeRequiresDepartment() || departmentId) && availablePrograms().length === 0">
                    No programs are available for the selected scope.
                </div>
                <div class="org-program-picker-empty" x-show="(!typeRequiresDepartment() || departmentId) && availablePrograms().length > 0 && filteredPrograms().length === 0">
                    No programs match your search.
                </div>
            </div>
        </div>
        @if($showCoverageErrors)
            @foreach(array_merge($errors->organization->get('program_ids'), ...array_values($errors->organization->get('program_ids.*'))) as $message)
                <p class="form-error" role="alert">{{ $message }}</p>
            @endforeach
        @endif
    </div>
