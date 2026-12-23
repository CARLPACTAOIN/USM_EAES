@php
    $windowHours = (int) config('services.eaes.evaluation_window_hours', 24);
    $windowOpenAt = $windowCloseAt?->copy()->subHours($windowHours);
    $now = now();
    $windowTotalSeconds = $windowOpenAt && $windowCloseAt
        ? max(1, (int) $windowOpenAt->diffInSeconds($windowCloseAt, false))
        : max(1, $windowHours * 3600);
    $windowRemainingSeconds = $windowCloseAt
        ? max(0, (int) $now->diffInSeconds($windowCloseAt, false))
        : 0;
    $remainingPercent = $windowOpen
        ? max(0, min(100, (int) round(($windowRemainingSeconds / $windowTotalSeconds) * 100)))
        : 0;
    $displayPercent = $existing ? 100 : $remainingPercent;
    $remainingHours = intdiv($windowRemainingSeconds, 3600);
    $remainingMinutes = intdiv($windowRemainingSeconds % 3600, 60);
    $deadlineTone = $existing
        ? 'submitted'
        : (! $windowOpen ? 'closed' : ($windowRemainingSeconds <= 7200 ? 'critical' : ($windowRemainingSeconds <= 21600 ? 'warning' : 'open')));
    $deadlineLabel = match ($deadlineTone) {
        'submitted' => 'Submitted',
        'closed' => 'Closed',
        'critical' => 'Critical',
        'warning' => 'Closing soon',
        default => 'Open',
    };
    $countdownFallback = match ($deadlineTone) {
        'submitted' => 'Submitted',
        'closed' => 'No time remaining',
        default => "{$remainingHours}h {$remainingMinutes}m left",
    };
    $eventDays = $event->eventDays->sortBy('day_number')->values();
    $formatTime = static fn ($time) => $time ? \Carbon\Carbon::parse((string) $time)->format('g:i A') : null;

    if ($eventDays->isNotEmpty()) {
        $firstDay = $eventDays->first();
        $lastDay = $eventDays->last();
        $firstTime = collect([$formatTime($firstDay->start_time), $formatTime($firstDay->end_time)])->filter()->implode(' - ');
        $scheduleSummary = $eventDays->count() === 1
            ? trim($firstDay->date->format('M d, Y') . ($firstTime ? " - {$firstTime}" : ''))
            : $firstDay->date->format('M d') . ' - ' . $lastDay->date->format('M d, Y') . ' - ' . $eventDays->count() . ' days';
    } else {
        $scheduleSummary = $event->start_date->format('M d, Y')
            . ($event->end_date && $event->end_date->ne($event->start_date) ? ' - ' . $event->end_date->format('M d, Y') : '');
    }

    $questionCount = count($categories);
    $unavailable ??= null;
    $validationState = $existing
        ? 'Evaluation submitted'
        : match ($unavailable['code'] ?? null) {
            'not_attendee' => 'Not recorded',
            'not_open' => 'Opens after the event',
            default => $windowOpen ? 'Pending evaluation' : 'Window closed',
        };
@endphp

<x-layouts.app :title="'Evaluation · ' . $event->title . ' — Eventia'">
    <div class="portal-evaluation-page"
         x-data="{
            answered: 0,
            closeIso: @js($windowCloseAt?->toIso8601String()),
            openIso: @js($windowOpenAt?->toIso8601String()),
            submitted: @js((bool) $existing),
            remainingSeconds: @js($windowRemainingSeconds),
            percent: @js($displayPercent),
            timer: null,
            countAnswered(form) {
                this.answered = form.querySelectorAll('[name^=section_scores]:checked').length
                    + [...form.querySelectorAll('[name^=text_answers]')].filter(field => field.value.trim() !== '').length;
            },
            init() {
                this.tick();
                this.timer = window.setInterval(() => this.tick(), 30000);
            },
            tick() {
                if (this.submitted) {
                    this.remainingSeconds = 0;
                    this.percent = 100;
                    return;
                }

                if (! this.closeIso || ! this.openIso) {
                    this.remainingSeconds = 0;
                    this.percent = 0;
                    return;
                }

                const closeAt = new Date(this.closeIso);
                const openAt = new Date(this.openIso);
                const now = new Date();
                const total = Math.max(1, Math.floor((closeAt - openAt) / 1000));
                this.remainingSeconds = Math.max(0, Math.floor((closeAt - now) / 1000));
                this.percent = Math.max(0, Math.min(100, Math.round((this.remainingSeconds / total) * 100)));
            },
            get remainingLabel() {
                if (this.submitted) {
                    return 'Submitted';
                }

                if (this.remainingSeconds <= 0) {
                    return 'No time remaining';
                }

                const hours = Math.floor(this.remainingSeconds / 3600);
                const minutes = Math.floor((this.remainingSeconds % 3600) / 60);
                return hours + 'h ' + minutes + 'm left';
            },
            get urgencyLabel() {
                if (this.submitted) {
                    return 'Submitted';
                }

                if (this.remainingSeconds <= 0) {
                    return 'Closed';
                }

                if (this.remainingSeconds <= 7200) {
                    return 'Critical';
                }

                if (this.remainingSeconds <= 21600) {
                    return 'Closing soon';
                }

                return 'Open';
            },
            get urgencyClass() {
                if (this.submitted) {
                    return 'portal-evaluation-status-card--submitted';
                }

                if (this.remainingSeconds <= 0) {
                    return 'portal-evaluation-status-card--closed';
                }

                if (this.remainingSeconds <= 7200) {
                    return 'portal-evaluation-status-card--critical';
                }

                if (this.remainingSeconds <= 21600) {
                    return 'portal-evaluation-status-card--warning';
                }

                return 'portal-evaluation-status-card--open';
            },
            get urgencyChipClass() {
                return 'portal-meta-chip--' + this.urgencyClass.replace('portal-evaluation-status-card--', '');
            }
         }">


        <x-page-header :title="$event->title" :description="'Student evaluation. Share optional feedback using the approved event form.'" />

        <dl class="eval-facts">
            <div><dt>Schedule</dt><dd>{{ $scheduleSummary }}</dd></div>
            <div><dt>Questions</dt><dd>{{ $questionCount }} {{ Str::plural('question', $questionCount) }}</dd></div>
            <div><dt>Attendance</dt><dd>{{ $validationState }}</dd></div>
            <div class="eval-deadline is-{{ $deadlineTone }}" :class="urgencyClass">
                <dt>Evaluation window. {{ ($unavailable['code'] ?? null) === 'not_open' ? 'Opens '.$windowOpenAt?->format('M d, Y g:i A').', closes' : (($windowOpen || $unavailable) ? 'Closes' : 'Closed') }} {{ $windowCloseAt?->format('M d, Y g:i A') ?? 'Unavailable' }}</dt>
@if($unavailable)
                <dd>{{ $unavailable['code'] === 'not_open' ? 'Not open yet' : 'Not available to you' }}</dd>
                @else
                <dd><span class="sr-only">Time remaining</span> <span x-text="remainingLabel">{{ $countdownFallback }}</span></dd>
                <div class="portal-evaluation-progress" role="progressbar" aria-label="Evaluation time remaining" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $displayPercent }}" :aria-valuenow="percent">
                    <span style="width: {{ $displayPercent }}%" :style="'width: ' + percent + '%'"></span>
                </div>
                @endif
            </div>
        </dl>

        <div class="eval-body">
            <main class="portal-evaluation-main">
                @if($errors->any())
                    <div class="portal-evaluation-alert" role="alert">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3.75m0 3.75h.008v.008H12V16.5Zm8.25 2.25-7.1-14.2a1.25 1.25 0 0 0-2.3 0l-7.1 14.2A1.25 1.25 0 0 0 4.86 20.5h14.28a1.25 1.25 0 0 0 1.11-1.75Z"/></svg>
                        <div>
                            <strong>Please review your answers.</strong>
                            <span>Some answers are missing or invalid.</span>
                        </div>
                    </div>
                @endif

                @if($existing)
                    <section class="portal-evaluation-state portal-evaluation-state--submitted">
                        <div class="portal-evaluation-state-icon" aria-hidden="true">
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        </div>
                        <div>
                            <span class="portal-evaluation-state-badge">Complete</span>
                            <h2>Evaluation submitted</h2>
                            <p>
                                You submitted your evaluation on {{ $existing->submitted_at?->format('M d, Y g:i A') ?? 'recorded submission time' }}.
                                Thank you for your feedback.
                            </p>
                            <a href="{{ route('portal') }}" class="btn btn-secondary">Return to portal</a>
                        </div>
                    </section>
                @elseif($unavailable)
                    <section class="portal-evaluation-state portal-evaluation-state--closed">
                        <div class="portal-evaluation-state-icon" aria-hidden="true">
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        </div>
                        <div>
                            <span class="portal-evaluation-state-badge">{{ $unavailable['code'] === 'not_open' ? 'Not open yet' : 'Not available' }}</span>
                            <h2>{{ $unavailable['code'] === 'not_open' ? 'Evaluation opens after the event' : 'You cannot evaluate this event' }}</h2>
                            <p>{{ $unavailable['message'] }}</p>
                            <a href="{{ route('portal') }}" class="btn btn-secondary">Return to portal</a>
                        </div>
                    </section>
                @elseif(!$windowOpen)
                    <section class="portal-evaluation-state portal-evaluation-state--closed">
                        <div class="portal-evaluation-state-icon" aria-hidden="true">
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                        </div>
                        <div>
                            <span class="portal-evaluation-state-badge">Deadline passed</span>
                            <h2>Window closed</h2>
                            <p>
                                The evaluation window for this event has closed.
                                @if($windowCloseAt)
                                    The deadline was {{ $windowCloseAt->format('M d, Y g:i A') }}.
                                @endif
                            </p>
                            <a href="{{ route('portal') }}" class="btn btn-secondary">Return to portal</a>
                        </div>
                    </section>
                @else
                    <form method="POST" action="{{ route('portal.evaluation.submit') }}" class="portal-evaluation-form"
                          x-data="confirmAction" x-init="$nextTick(() => countAnswered($root))" @input="countAnswered($root)" @submit.prevent="askConfirm('Are you sure you want to submit this evaluation? This action cannot be undone.', $el)">
                        @csrf
                        <input type="hidden" name="event_id" value="{{ $event->id }}">

                        <div class="portal-evaluation-form-head">
                            <div>
                                <h2>Evaluate this event</h2>
                                <p>Rate from 1 to 5 or write your answer. Required questions are marked with an asterisk.</p>
                                <p>Your ratings and answers are confidential. Organizers won't see your name. Avoid including details that could identify you.</p>
                            </div>
                            
                        </div>

                        <div class="portal-evaluation-question-list">
                            @foreach($categories as $key => $category)
                                @php($scaleLabels = $category['scale_labels'] ?? [])
                                @php($isOpenEnded = $category['type'] === \App\Support\EvaluationQuestions::TYPE_OPEN_ENDED)
                                <section class="portal-evaluation-question">
                                    <div class="portal-evaluation-question-top">
                                        <span class="portal-evaluation-question-number" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <div>
                                            <label class="portal-evaluation-question-label" id="question-label-{{ $key }}" @if($isOpenEnded) for="answer_{{ $key }}" @endif>
                                                {{ $category['label'] }}
                                                @if($category['required'])
                                                    <span aria-label="required">*</span>
                                                @endif
                                            </label>
                                            @if(! empty($category['description']))
                                                <p>{{ $category['description'] }}</p>
                                            @endif
                                        </div>
                                    </div>

                                    @if($isOpenEnded)
                                        <textarea name="text_answers[{{ $key }}]" id="answer_{{ $key }}" rows="4"
                                                  class="form-input @error("text_answers.$key") form-input-error @enderror"
                                                  maxlength="{{ \App\Support\EvaluationQuestions::TEXT_ANSWER_MAX }}"
                                                  @required($category['required'])>{{ old("text_answers.$key") }}</textarea>
                                        @error("text_answers.$key") <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                    @else
                                    <div class="portal-evaluation-likert" role="radiogroup" aria-labelledby="question-label-{{ $key }}">
                                        @for($i = (int) $category['scale_min']; $i <= (int) $category['scale_max']; $i++)
                                            <div class="portal-evaluation-likert-option">
                                                <input type="radio"
                                                       name="section_scores[{{ $key }}]"
                                                       id="rating_{{ $key }}_{{ $i }}"
                                                       value="{{ $i }}"
                                                       {{ old("section_scores.$key") == $i ? 'checked' : '' }}
                                                       {{ $category['required'] ? 'required' : '' }}>
                                                <label for="rating_{{ $key }}_{{ $i }}">
                                                    <span>{{ $i }}</span>
                                                    <small>{{ $scaleLabels[(string) $i] ?? '' }}</small>
                                                </label>
                                            </div>
                                        @endfor
                                    </div>
                                    @endif
                                    @error("section_scores.$key") <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </section>
                            @endforeach

                            <section class="portal-evaluation-comment">
                                <label for="open_comment" class="portal-evaluation-question-label">Additional comments</label>
                                <p>Optional open comment for details that ratings cannot capture.</p>
                                <textarea name="open_comment" id="open_comment" rows="4"
                                          placeholder="Share your thoughts about this event..."
                                          class="form-input @error('open_comment') form-input-error @enderror"
                                          maxlength="2000">{{ old('open_comment') }}</textarea>
                                <span class="form-helper">Comments can be in English, Tagalog, or Taglish.</span>
                                @error('open_comment') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                            </section>
                        </div>

                        <div class="portal-evaluation-actions">
                            <p class="eval-progress" aria-live="polite"><strong x-text="answered">0</strong> of {{ $questionCount }} answered</p>
                            <a href="{{ route('portal') }}" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                Submit Evaluation
                            </button>
                        </div>

                        <template x-if="showConfirm">
                            <div class="modal-backdrop" @click.self="cancelConfirm()" @keydown.escape.window="cancelConfirm()">
                                <div class="modal-content p-6">
                                    <div class="text-center">
                                        <div class="w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4" style="background-color: var(--color-warning-light);">
                                            <svg class="w-6 h-6" style="color: var(--color-warning);" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
                                        </div>
                                        <h3 class="text-lg font-semibold text-(--color-text-primary) mb-2">Confirm submission</h3>
                                        <p class="text-sm text-(--color-text-secondary)" x-text="confirmMessage"></p>
                                    </div>
                                    <div class="flex gap-3 mt-6 justify-center">
                                        <button type="button" @click="cancelConfirm()" class="btn btn-secondary">Cancel</button>
                                        <button type="button" @click="doConfirm()" class="btn btn-primary">Yes, submit</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </form>
                @endif
            </main>

            
        </div>
    </div>
</x-layouts.app>
