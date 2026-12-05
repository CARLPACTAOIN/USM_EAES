@props(['questions', 'name' => null])

{{-- Emits evaluation-questions-changed with the full question list after every edit. --}}
<div {{ $attributes->class('question-builder') }}
     x-id="['question']"
     x-data="evaluationQuestionBuilder({ questions: @js($questions), max: @js(\App\Support\EvaluationQuestions::MAX_QUESTIONS) })">
    <p class="sr-only" aria-live="polite" x-text="announcement"></p>

    <ol class="question-builder-list">
        <template x-for="(question, index) in questions" :key="question.uid">
            <li class="question-builder-item" :data-question="question.uid">
                <div class="question-builder-head">
                    <p class="question-builder-title">Question <span x-text="index + 1"></span><span class="question-builder-type" x-text="typeLabel(question.type)"></span></p>
                    <div class="question-builder-actions">
                        <button type="button" class="btn btn-ghost btn-icon" data-move="up" @click="move(index, -1)" :disabled="index === 0" :aria-label="'Move question ' + (index + 1) + ' up'">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                        </button>
                        <button type="button" class="btn btn-ghost btn-icon" data-move="down" @click="move(index, 1)" :disabled="index === questions.length - 1" :aria-label="'Move question ' + (index + 1) + ' down'">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <button type="button" class="btn btn-ghost" @click="remove(index)" :disabled="questions.length <= 1" :aria-label="'Remove question ' + (index + 1)">Remove</button>
                    </div>
                </div>

                <div>
                    <label class="form-label" :for="$id('question') + '-label-' + question.uid">Question text <span class="text-(--color-destructive)" aria-hidden="true">*</span></label>
                    <input type="text" class="form-input" data-question-label maxlength="180" aria-required="true" :id="$id('question') + '-label-' + question.uid"
                           x-model="question.label" @input="changed()"
                           :placeholder="question.type === 'open_ended' ? 'e.g. What should we improve next time?' : 'e.g. Relevance of the topic'">
                </div>
                <div>
                    <label class="form-label" :for="$id('question') + '-description-' + question.uid">Description (optional)</label>
                    <textarea class="form-input" rows="2" maxlength="500" :id="$id('question') + '-description-' + question.uid"
                              x-model="question.description" @input="changed()"></textarea>
                </div>

                <div class="question-builder-foot">
                    <p class="form-helper" x-text="question.type === 'open_ended' ? 'Attendees type an answer.' : 'Attendees rate from 1 (Poor) to 5 (Excellent).'"></p>
                    <label class="question-builder-required">
                        <input type="checkbox" x-model="question.required" @change="changed()">
                        <span>Required</span>
                    </label>
                </div>

                @if($name)
                    <template x-for="field in ['id', 'label', 'description', 'type', 'required']" :key="field">
                        <input type="hidden" :name="@js($name) + '[' + index + '][' + field + ']'" :value="field === 'required' ? (question.required ? 1 : 0) : question[field]">
                    </template>
                @endif
            </li>
        </template>
    </ol>

    <p class="form-error" x-show="!hasLikert" x-cloak>Add at least one Likert scale question. Event ratings come from these answers.</p>

    <div class="question-builder-add" @click.outside="adding = false" @keydown.escape.stop="closeAdd()">
        <div class="question-builder-add-row">
            <button type="button" class="btn btn-secondary" x-ref="add" @click="adding = !adding" :aria-expanded="adding.toString()" :disabled="questions.length >= max">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add question
            </button>
            <span class="form-helper"><span x-text="questions.length">{{ count($questions) }}</span> of <span x-text="max"></span> questions</span>
        </div>
        <div class="question-builder-types" x-show="adding" x-cloak role="group" aria-label="Question type">
            <button type="button" class="question-builder-choice" @click="add('likert')">
                <strong>Likert scale</strong>
                <span>Attendees rate from 1 to 5</span>
            </button>
            <button type="button" class="question-builder-choice" @click="add('open_ended')">
                <strong>Open-ended</strong>
                <span>Attendees write their answer</span>
            </button>
        </div>
    </div>
</div>
