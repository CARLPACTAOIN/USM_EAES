@php
    $reopenAppointment = $errors->osa->any() && (old('osa_appointment_form') || $errors->osa->hasAny(['osa_user_id', 'osa_email']));
@endphp

<div class="contents" x-data="{ picked: @js((bool) $oldOsaPerson) }">
    <x-modal class="access-workspace-modal" id="osa-appointment-modal"
             title="Add OSA staff"
             subtitle="Appoint an existing Eventia account. At least one OSA assignment must stay active."
             :form="['action' => route('dashboard.admin-users.osa.appoint')]"
             :open-on-load="$reopenAppointment">
        <x-error-summary bag="osa" title="OSA assignment was not saved." :fields="['osa_user_id' => 'osa-person-input', 'osa_email' => 'osa-person-input']" :when="$reopenAppointment" />
        <input type="hidden" name="osa_appointment_form" value="1">

        <x-person-picker id="osa-person"
                         class="person-picker-form-field"
                         :endpoint="route('dashboard.admin-users.osa.search')"
                         label="Person"
                         label-class="form-label"
                         name="osa_user_id"
                         :selected="$oldOsaPerson"
                         :invalid="$errors->osa->hasAny(['osa_user_id', 'osa_email', 'osa'])"
                         x-on:person-selected="picked = true"
                         x-on:person-cleared="picked = false" />
        <x-slot:footer>
            <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary" :disabled="!picked">Add OSA staff</button>
        </x-slot:footer>
    </x-modal>
</div>
