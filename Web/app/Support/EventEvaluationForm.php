<?php

namespace App\Support;

use App\Models\EvaluationFormVersion;
use App\Models\Event;
use App\Models\User;

class EventEvaluationForm
{
    public const DEFAULT_TITLE = 'Event Evaluation';

    /**
     * @return list<array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function questionsForEvent(Event $event): array
    {
        $event->loadMissing('evaluationFormVersion');
        $questions = $event->evaluationFormVersion?->questions;

        if (is_array($questions)) {
            $normalized = EvaluationQuestions::normalize($questions);

            if ($normalized !== []) {
                return $normalized;
            }
        }

        return EvaluationQuestions::defaultSchema();
    }

    /**
     * @return array<string, array{label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function questionMapForEvent(Event $event): array
    {
        return EvaluationQuestions::toQuestionMap(self::questionsForEvent($event));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function likertMapForEvent(Event $event): array
    {
        return array_filter(
            self::questionMapForEvent($event),
            fn (array $question): bool => $question['type'] === EvaluationQuestions::TYPE_LIKERT
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function openEndedMapForEvent(Event $event): array
    {
        return array_filter(
            self::questionMapForEvent($event),
            fn (array $question): bool => $question['type'] === EvaluationQuestions::TYPE_OPEN_ENDED
        );
    }

    /**
     * Questions to show in an editor: the draft when there is one, otherwise the current form.
     *
     * @return list<array{id: string, label: string, description: string, type: string, required: bool}>
     */
    public static function editableQuestions(Event $event): array
    {
        return self::draftedQuestions($event)
            ?? array_map(EvaluationQuestions::editable(...), self::questionsForEvent($event));
    }

    public static function hasLockedForm(Event $event): bool
    {
        $event->loadMissing('evaluationFormVersion');
        $form = $event->evaluationFormVersion;

        return $form instanceof EvaluationFormVersion
            && $form->locked_at !== null
            && EvaluationQuestions::normalize($form->questions ?? []) !== [];
    }

    /**
     * Questions as the organizer drafted them, including incomplete rows. Null when untouched.
     *
     * @return list<array{id: string, label: string, description: string, type: string, required: bool}>|null
     */
    public static function draftedQuestions(Event $event): ?array
    {
        $drafted = data_get($event->target_demographics, 'evaluation_questions');

        if (! is_array($drafted) || $drafted === []) {
            return null;
        }

        return collect($drafted)
            ->filter(fn (mixed $question): bool => is_array($question))
            ->map(fn (array $question): array => EvaluationQuestions::editable($question))
            ->values()
            ->all();
    }

    /**
     * Questions under preparation for an editable proposal, otherwise the locked form.
     *
     * @return list<array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function proposedQuestions(Event $event): array
    {
        if (in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true)) {
            $drafted = EvaluationQuestions::normalize(self::draftedQuestions($event) ?? []);

            if ($drafted !== []) {
                return $drafted;
            }
        }

        return self::questionsForEvent($event);
    }

    /**
     * Snapshot the proposed questions, keeping the current version when nothing changed.
     */
    public static function lockForSubmission(Event $event, User $actor): void
    {
        $proposed = self::proposedQuestions($event);

        // Loose comparison: jsonb storage does not preserve key order.
        if (self::hasLockedForm($event) && $proposed == self::questionsForEvent($event)) {
            return;
        }

        self::createForEvent($event, $actor, $proposed, 'Evaluation - '.$event->title);
    }

    /**
     * @param  array<int|string, mixed>|null  $questions
     */
    public static function createForEvent(
        Event $event,
        ?User $creator,
        ?array $questions,
        ?string $title = null
    ): EvaluationFormVersion {
        $normalized = EvaluationQuestions::normalize($questions ?? []);

        if ($normalized === []) {
            $normalized = EvaluationQuestions::defaultSchema();
        }

        $form = EvaluationFormVersion::create([
            'event_id' => $event->id,
            'title' => $title ?: self::DEFAULT_TITLE,
            'questions' => $normalized,
            'created_by' => $creator?->id,
            'locked_at' => now(),
        ]);

        $event->forceFill(['evaluation_form_version_id' => $form->id])->save();
        $event->setRelation('evaluationFormVersion', $form);

        return $form;
    }
}
