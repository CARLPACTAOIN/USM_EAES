<x-layouts.app :title="'Attendance corrections — Eventia'">
    <div class="space-y-5">
        <x-breadcrumb :items="[
            \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user()),
            ['label' => $event->title, 'url' => $eventUrl],
            ['label' => 'Attendance corrections'],
        ]" />
        <x-page-header title="Attendance corrections" description="Add a Time-In or Time-Out that a scanner missed. Each correction is labeled and logged with your name and reason." />

        <x-error-summary title="The correction was not saved." />

        <form method="POST" action="{{ route('dashboard.events.attendance-corrections.store', $event) }}" class="card p-4 sm:p-5 space-y-4"
              aria-labelledby="add-correction-heading" x-data="{ scope: @js(old('scope_id', $scopes->first()->id)) }">
            @csrf
            <div class="section-head"><h2 id="add-correction-heading">Add a missed scan</h2></div>

            @if($scopes->count() > 1)
                <div>
                    <label for="scope_id" class="form-label">Participating organization</label>
                    <select id="scope_id" name="scope_id" x-model="scope" class="form-input form-select">
                        @foreach($scopes as $scope)
                            <option value="{{ $scope->id }}">{{ $scope->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <input type="hidden" name="scope_id" value="{{ $scopes->first()->id }}">
            @endif

            <div>
                <x-person-picker id="correction-student" :endpoint="route('dashboard.events.attendance-corrections.search', $event)"
                                 label="Student" label-class="form-label" name="student_id" placeholder="Search the event audience" params="{ scope }"
                                 :selected="$student ? $student->only(['id', 'name', 'email']) + ['detail' => $student->student_id_number] : null"
                                 :invalid="$errors->has('student_id')" />
                @error('student_id') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="scan_type" class="form-label">Missed scan</label>
                    <select id="scan_type" name="scan_type" class="form-input form-select @error('scan_type') form-input-error @enderror">
                        <option value="time_in" @selected(old('scan_type') !== 'time_out')>Time-In</option>
                        <option value="time_out" @selected(old('scan_type') === 'time_out')>Time-Out</option>
                    </select>
                    @error('scan_type') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="scanned_at" class="form-label">Date and time</label>
                    <input type="datetime-local" id="scanned_at" name="scanned_at" required max="{{ now()->format('Y-m-d\TH:i') }}"
                           value="{{ old('scanned_at', $event->start_date->format('Y-m-d').'T'.substr($event->eventDays()->orderBy('day_number')->value('start_time') ?? '08:00', 0, 5)) }}"
                           class="form-input @error('scanned_at') form-input-error @enderror">
                    @error('scanned_at') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label for="reason" class="form-label">Reason <span class="text-(--color-destructive)">*</span></label>
                <textarea id="reason" name="reason" rows="2" maxlength="1000" required placeholder="Example: Scanner battery died; name is on the paper list."
                          class="form-input @error('reason') form-input-error @enderror">{{ old('reason') }}</textarea>
                @error('reason') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primary">Add correction</button>
        </form>

        <section class="card overflow-hidden" aria-labelledby="corrections-heading">
            <div class="section-head p-4 pb-0"><h2 id="corrections-heading">Corrections</h2></div>
            @if($corrections->isEmpty())
                <p class="p-4 text-sm text-(--color-text-secondary)">No corrections for this event.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>Student</th><th>Added scan</th><th>Organization</th><th>Reason</th><th>Added by</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($corrections as $correction)
                                <tr>
                                    <td>{{ $correction->student?->name ?? 'Unknown' }}<span class="block text-xs font-data">{{ $correction->student?->student_id_number }}</span></td>
                                    <td>{{ $correction->scan_type === 'time_in' ? 'Time-In' : 'Time-Out' }}<span class="block text-xs">{{ $correction->scanned_at->format('M j, Y g:i A') }}</span></td>
                                    <td>{{ $correction->participationScope?->displayName() }}</td>
                                    <td>{{ $correction->correction_reason }}</td>
                                    <td>{{ $correction->corrector?->name ?? 'Unknown' }}<span class="block text-xs">{{ $correction->created_at->format('M j, Y g:i A') }}</span></td>
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('dashboard.events.attendance-corrections.destroy', [$event, $correction]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-secondary btn-sm" aria-label="Remove this correction for {{ $correction->student?->name }}">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($corrections->hasPages())
                    <div class="card-footer">{{ $corrections->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>
