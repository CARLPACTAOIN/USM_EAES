@php
    $reopenAppointment = $errors->appointment->any() && (old('institutional_appointment_form') || !$errors->appointment->has('reason'));
@endphp

<div class="contents" x-data="{ role: @js(old('appointment_role', 'Organization Adviser')), scope: @js(old('appointment_scope', '')), picked: @js((bool) $oldAppointmentPerson) }"
          x-init="$watch('role', (value, previous) => { if ((value === 'Chief Security') !== (previous === 'Chief Security')) Alpine.$data(document.getElementById('appointment-person')).clear(false) })">
    <x-modal class="access-workspace-modal" id="appointment-modal"
             title="Appoint approver"
             subtitle="Choose an eligible account for the school year. Saving a new appointment for the same role and scope replaces the current appointee."
             :form="['action' => route('dashboard.institutional-appointments.store')]"
             :open-on-load="$reopenAppointment">
        <x-error-summary bag="appointment" title="Appointment was not saved." :fields="['appointment_user_id' => 'appointment-person-input', 'appointment_email' => 'appointment-person-input']" :when="$reopenAppointment" />
        <input type="hidden" name="institutional_appointment_form" value="1">

        <div>
            <label for="appointment-role" class="form-label">Role</label>
            <select id="appointment-role" name="appointment_role" class="form-input form-select" x-model="role" @change="scope = ''" required>
                @foreach(array_keys(\App\Services\AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS) as $role)
                    <option value="{{ $role }}">{{ $role }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="appointment-year" class="form-label">School year</label>
            <select id="appointment-year" name="appointment_year" class="form-input form-select" required>
                <option value="">Select school year</option>
                @foreach($schoolYears->where('status', '!=', 'closed') as $year)
                    <option value="{{ $year->id }}" @selected(old('appointment_year', $schoolYears->firstWhere('status', 'active')?->id) === $year->id)>{{ $year->label }}{{ $year->status === 'draft' ? ' (Draft)' : '' }}</option>
                @endforeach
            </select>
        </div>
        @foreach([
            'Organization Adviser' => ['Organization', $activeOrganizations, fn ($item) => filled($item->acronym) ? $item->acronym.' — '.$item->name : $item->name, null],
            'Department Chairperson' => ['Department', $colleges->flatMap->departments, fn ($item) => $item->name, fn ($item) => $item->college->name],
            'College Dean' => ['College', $colleges, fn ($item) => $item->name, null],
        ] as $appointmentRole => [$scopeLabel, $scopes, $scopeName, $scopeGroup])
            <div x-show="role === @js($appointmentRole)" x-cloak>
                <label for="appointment-{{ strtolower($scopeLabel) }}" class="form-label">{{ $scopeLabel }}</label>
                <select id="appointment-{{ strtolower($scopeLabel) }}" name="appointment_scope" class="form-input form-select" data-searchable
                        x-model="scope" :disabled="role !== @js($appointmentRole)" :required="role === @js($appointmentRole)">
                    <option value="">Select {{ strtolower($scopeLabel) }}</option>
                    @if($scopeGroup)
                        @foreach($scopes->groupBy($scopeGroup) as $groupLabel => $groupItems)
                            <optgroup label="{{ $groupLabel }}">
                                @foreach($groupItems as $item)
                                    <option value="{{ $item->id }}">{{ $scopeName($item) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    @else
                        @foreach($scopes as $item)
                            <option value="{{ $item->id }}">{{ $scopeName($item) }}</option>
                        @endforeach
                    @endif
                </select>
            </div>
        @endforeach
        <p class="text-sm text-(--color-text-secondary)" x-show="role === 'Chief Security'" x-cloak>University-wide</p>
        <x-person-picker id="appointment-person"
                         class="person-picker-form-field"
                         :endpoint="route('dashboard.institutional-appointments.search')"
                         params="{ role }"
                         label="Person"
                         label-class="form-label"
                         name="appointment_user_id"
                         :selected="$oldAppointmentPerson"
                         :invalid="$errors->appointment->hasAny(['appointment_user_id', 'appointment_email'])"
                         x-on:person-selected="picked = true"
                         x-on:person-cleared="picked = false" />
        <x-slot:footer>
            <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary" :disabled="!picked">Save appointment</button>
        </x-slot:footer>
    </x-modal>
</div>
