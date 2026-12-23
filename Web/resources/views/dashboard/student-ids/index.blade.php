<x-layouts.app :title="'Student IDs — Eventia'">
    <div class="admin-access-page">
        <x-page-header title="Student IDs" description="Correct a student ID number or QR code. Students cannot change either one after saving it." />

        <x-error-summary title="The correction was not saved." />

        <section class="card p-4 sm:p-5" aria-labelledby="find-student-heading">
            <div class="section-head"><h2 id="find-student-heading">Find a student</h2></div>
            <div x-data @person-selected="window.location.href = @js(route('dashboard.student-ids')) + '?student=' + $event.detail.id">
                <x-person-picker id="student-identity-picker"
                                 :endpoint="route('dashboard.student-ids.search')"
                                 label="Student"
                                 placeholder="Search students"
                                 :selected="$student ? $student->only(['id', 'name', 'email']) + ['detail' => $student->student_id_number] : null" />
            </div>
        </section>

        @if($student)
            <form method="POST" action="{{ route('dashboard.student-ids.update', $student) }}" class="card p-4 sm:p-5 space-y-4" aria-labelledby="correct-student-heading">
                @csrf
                @method('PATCH')
                <div class="section-head"><h2 id="correct-student-heading">Correct ID details</h2></div>
                <p class="text-sm text-(--color-text-secondary)">Check the student's physical ID card first. Leave a field blank to clear it, so the rightful owner can register it. Attendance already recorded stays with this account.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="student_id_number" class="form-label">Student ID number</label>
                        <input type="text" id="student_id_number" name="student_id_number" maxlength="20" autocomplete="off"
                               value="{{ old('student_id_number', $student->student_id_number) }}"
                               class="form-input font-data @error('student_id_number') form-input-error @enderror"
                               @error('student_id_number') aria-invalid="true" aria-describedby="student_id_number-error" @enderror>
                        @error('student_id_number') <p id="student_id_number-error" class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="qr_code_value" class="form-label">QR code value</label>
                        <input type="text" id="qr_code_value" name="qr_code_value" maxlength="255" autocomplete="off"
                               value="{{ old('qr_code_value', $student->qr_code_value) }}"
                               class="form-input font-data @error('qr_code_value') form-input-error @enderror"
                               @error('qr_code_value') aria-invalid="true" aria-describedby="qr_code_value-error" @enderror>
                        @error('qr_code_value') <p id="qr_code_value-error" class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label for="reason" class="form-label">Reason <span class="text-(--color-destructive)">*</span></label>
                    <textarea id="reason" name="reason" rows="2" maxlength="1000" required
                              class="form-input @error('reason') form-input-error @enderror"
                              @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                    @error('reason') <p id="reason-error" class="form-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn btn-primary">Save correction</button>
            </form>

            @if(blank($student->student_id_number) && blank($student->qr_code_value))
                <form method="POST" action="{{ route('dashboard.student-ids.staff', $student) }}" class="card p-4 sm:p-5 space-y-4" aria-labelledby="staff-account-heading">
                    @csrf
                    <div class="section-head"><h2 id="staff-account-heading">Not a student?</h2></div>
                    <p class="text-sm text-(--color-text-secondary)">Addresses that start with “s.” open as student accounts. If this person is staff, change the account so they can be appointed as staff.</p>
                    <div>
                        <label for="staff_reason" class="form-label">Reason <span class="text-(--color-destructive)">*</span></label>
                        <input type="text" id="staff_reason" name="staff_reason" maxlength="1000" required value="{{ old('staff_reason') }}" class="form-input @error('staff_reason') form-input-error @enderror">
                        @error('staff_reason') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn btn-secondary">Change to staff account</button>
                </form>
            @endif

            <section class="card overflow-hidden" aria-labelledby="identity-history-heading">
                <div class="section-head p-4 pb-0"><h2 id="identity-history-heading">History</h2></div>
                @if($history->isEmpty())
                    <p class="p-4 text-sm text-(--color-text-secondary)">No changes recorded.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead><tr><th>Date</th><th>Changed by</th><th>Student ID</th><th>QR code</th><th>Reason</th></tr></thead>
                            <tbody>
                                @foreach($history as $entry)
                                    @php($after = $entry->details['after'] ?? $entry->details)
                                    <tr>
                                        <td>{{ $entry->created_at->format('M j, Y g:i A') }}</td>
                                        <td>{{ $entry->admin?->name ?? 'Unknown' }}</td>
                                        <td class="font-data">{{ $after['student_id_number'] ?: 'Cleared' }}</td>
                                        <td class="font-data break-all">{{ $after['qr_code_value'] ?: 'Cleared' }}</td>
                                        <td>{{ $entry->details['reason'] ?? 'Registered by the student' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
