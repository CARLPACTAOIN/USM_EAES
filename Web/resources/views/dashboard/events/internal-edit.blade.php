<x-layouts.app title="Internal event — Eventia">
    <x-page-header :title="$event->exists ? 'Edit internal event' : 'Create internal event'" />
    <div class="max-w-3xl space-y-4">
        <p>For members-only activities that don't need a Student Activity Permit. OSA sees only how many internal events your organization has published.</p>
        <x-error-summary />
        <form method="POST" class="space-y-4" action="{{ $event->exists ? route('dashboard.internal-events.update', $event) : route('dashboard.internal-events.store') }}">
            @csrf
            @if($event->exists)
                @method('PATCH')
            @endif
            <section class="card space-y-3 p-5" x-data="{ locationType: @js(old('location_type', $event->location_type ?? 'on-campus')) }">
                <h2 class="font-semibold">Details</h2>
                <label class="block">Title
                    <input name="title" class="form-input" maxlength="255" value="{{ old('title', $event->title) }}">
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>Location type
                        <select name="location_type" class="form-input" x-model="locationType">
                            <option value="on-campus">On campus</option>
                            <option value="off-campus">Off campus</option>
                            <option value="online">Online</option>
                        </select>
                    </label>
                    <label x-show="locationType === 'on-campus'">Venue
                        <select name="venue_id" class="form-input" :disabled="locationType !== 'on-campus'">
                            <option value="">Use location details</option>
                            @foreach($venues->groupBy('building_id') as $spaces)
                                <optgroup label="{{ $spaces->first()->building->name }} ({{ $spaces->first()->building->campus_location }})">
                                    @foreach($spaces as $venue)
                                        <option value="{{ $venue->id }}" @selected(old('venue_id', $event->venue_id) === $venue->id)>{{ $venue->label() }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="block"><span x-text="locationType === 'on-campus' ? 'Location details (needed if no venue is selected)' : (locationType === 'online' ? 'Meeting link or platform' : 'Venue name and address')">Location details</span>
                    <input name="location_details" class="form-input" maxlength="255" value="{{ old('location_details', $event->location_details) }}">
                </label>
            </section>
            @if($event->status !== 'approved')
            <section class="card space-y-3 p-5" x-data="{ rows: @js(old('sessions', $sessions ?: [['date' => '', 'start_time' => '', 'end_time' => '']])) }">
                <h2 class="font-semibold">Schedule</h2>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex flex-wrap items-end gap-3">
                        <label>Date<input class="form-input" type="date" :name="'sessions['+i+'][date]'" x-model="row.date"></label>
                        <label>Start<input class="form-input" type="time" :name="'sessions['+i+'][start_time]'" x-model="row.start_time"></label>
                        <label>End<input class="form-input" type="time" :name="'sessions['+i+'][end_time]'" x-model="row.end_time"></label>
                        <button type="button" class="btn btn-secondary" x-show="rows.length > 1" @click="rows.splice(i, 1)">Remove</button>
                    </div>
                </template>
                <button type="button" class="btn btn-secondary" @click="rows.push({date:'',start_time:'',end_time:''})">Add session</button>
            </section>
            <section class="card space-y-3 p-5">
                <h2 class="font-semibold">Attendance rules</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>Late cutoff (minutes after start)
                        <input type="number" name="event_late_cutoff_min" class="form-input" min="0" max="240" value="{{ old('event_late_cutoff_min', $event->event_late_cutoff_min ?? 15) }}">
                    </label>
                    <label>Early departure buffer (minutes)
                        <input type="number" name="left_early_buffer_min" class="form-input" min="0" max="240" value="{{ old('left_early_buffer_min', $event->left_early_buffer_min ?? 15) }}">
                    </label>
                </div>
            </section>
            @endif
            <section class="card space-y-3 p-5">
                <h2 class="font-semibold">Confirmation</h2>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="confirmation" value="1" class="mt-1" @checked(old('confirmation'))>
                    I confirm this activity is for our own members and does not need a Student Activity Permit.
                </label>
            </section>
            <div class="flex flex-wrap gap-3">
                @if($event->status === 'approved')
                    <button class="btn btn-primary" name="action" value="update">Save changes</button>
                @else
                    <button class="btn btn-secondary" name="action" value="draft">Save draft</button>
                    <button class="btn btn-primary" name="action" value="publish">Publish event</button>
                @endif
            </div>
        </form>
        @if($event->status === 'draft')
            <form method="POST" action="{{ route('dashboard.internal-events.destroy', $event) }}" onsubmit="return confirm('Delete this draft?')">
                @csrf
                @method('DELETE')
                <button class="btn btn-secondary">Delete draft</button>
            </form>
        @endif
    </div>
</x-layouts.app>
