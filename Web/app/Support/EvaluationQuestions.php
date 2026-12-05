<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EvaluationQuestions
{
    public const MAX_QUESTIONS = 10;

    public const TYPE_LIKERT = 'likert';

    public const TYPE_OPEN_ENDED = 'open_ended';

    // "rating" is the Likert alias API clients sent before types existed.
    public const TYPES = [self::TYPE_LIKERT, self::TYPE_OPEN_ENDED, 'rating'];

    public const TEXT_ANSWER_MAX = 2000;

    private const SCALE_LABELS = [
        '1' => 'Poor',
        '2' => 'Fair',
        '3' => 'Satisfactory',
        '4' => 'Very good',
        '5' => 'Excellent',
    ];

    /**
     * V1 evaluation categories used by the current backend coverage.
     *
     * @return array<string, array{label: string, description: string}>
     */
    public static function all(): array
    {
        return [
            'attainment_of_objectives' => [
                'label' => 'Attainment of objectives',
                'description' => 'Were the stated objectives of the activity met?',
            ],
            'speaker_mastery' => [
                'label' => 'Speaker or facilitator mastery',
                'description' => 'How well did the speaker or facilitator deliver the content?',
            ],
            'venue_comfort' => [
                'label' => 'Venue and comfort',
                'description' => 'Was the venue appropriate, comfortable, and well prepared?',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return list<array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function defaultSchema(): array
    {
        $questions = [];

        foreach (self::all() as $key => $question) {
            $questions[] = self::schemaItem($key, $question['label'], $question['description']);
        }

        return $questions;
    }

    /**
     * @param  array<int|string, mixed>  $questions
     * @return list<array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function normalize(array $questions): array
    {
        $normalized = [];
        $seen = [];

        foreach (array_values($questions) as $index => $question) {
            if (! is_array($question)) {
                continue;
            }

            $label = trim((string) ($question['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $description = trim((string) ($question['description'] ?? ''));
            $baseId = self::normalizeId((string) ($question['id'] ?? ''), $label, $index);
            $id = $baseId;
            $counter = 2;

            while (isset($seen[$id])) {
                $id = $baseId.'_'.$counter;
                $counter++;
            }

            $seen[$id] = true;
            $normalized[] = self::schemaItem(
                $id,
                $label,
                $description,
                self::isRequired($question),
                self::typeOf($question)
            );
        }

        return $normalized;
    }

    /**
     * @param  list<array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>  $questions
     * @return array<string, array{label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}>
     */
    public static function toQuestionMap(array $questions): array
    {
        $map = [];

        foreach ($questions as $question) {
            $map[$question['id']] = Arr::except($question, 'id');
        }

        return $map;
    }

    /**
     * @return array{id: string, label: string, description: string, required: bool, type: string, scale_min?: int, scale_max?: int, scale_labels?: array<string, string>}
     */
    private static function schemaItem(string $id, string $label, string $description, bool $required = true, string $type = self::TYPE_LIKERT): array
    {
        $item = [
            'id' => $id,
            'label' => $label,
            'description' => $description,
            'required' => $required,
            'type' => $type,
        ];

        return $type === self::TYPE_OPEN_ENDED ? $item : [
            ...$item,
            'scale_min' => 1,
            'scale_max' => 5,
            'scale_labels' => self::SCALE_LABELS,
        ];
    }

    /**
     * Questions saved before types existed are Likert questions.
     *
     * @param  array<string, mixed>  $question
     */
    public static function typeOf(array $question): string
    {
        return ($question['type'] ?? null) === self::TYPE_OPEN_ENDED ? self::TYPE_OPEN_ENDED : self::TYPE_LIKERT;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    public static function isRequired(array $question): bool
    {
        return filter_var($question['required'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * Editable fields of a question, kept as drafted.
     *
     * @param  array<string, mixed>  $question
     * @return array{id: string, label: string, description: string, type: string, required: bool}
     */
    public static function editable(array $question): array
    {
        return [
            'id' => (string) ($question['id'] ?? ''),
            'label' => (string) ($question['label'] ?? ''),
            'description' => (string) ($question['description'] ?? ''),
            'type' => self::typeOf($question),
            'required' => self::isRequired($question),
        ];
    }

    /**
     * Ratings, analytics and Gawad scores depend on at least one Likert question.
     */
    public static function hasLikert(mixed $questions): bool
    {
        return is_array($questions) && collect($questions)->contains(
            fn (mixed $question): bool => is_array($question) && self::typeOf($question) === self::TYPE_LIKERT
        );
    }

    /**
     * Validation rules for a complete question list.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $field): array
    {
        return [
            $field => ['required', 'array', 'min:1', 'max:'.self::MAX_QUESTIONS, function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::hasLikert($value)) {
                    $fail('Add at least one Likert scale question.');
                }
            }],
            ...self::itemRules($field, 'required'),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function itemRules(string $field, string $labelPresence): array
    {
        return [
            $field.'.*' => ['array'],
            $field.'.*.id' => ['nullable', 'string', 'max:80'],
            $field.'.*.label' => [$labelPresence, 'string', 'max:180'],
            $field.'.*.description' => ['nullable', 'string', 'max:500'],
            $field.'.*.type' => ['nullable', Rule::in(self::TYPES)],
            $field.'.*.required' => ['nullable', 'boolean'],
        ];
    }

    private static function normalizeId(string $id, string $label, int $index): string
    {
        $candidate = trim($id) !== '' ? $id : $label;
        $candidate = Str::of($candidate)
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->toString();

        return $candidate !== '' ? $candidate : 'question_'.($index + 1);
    }
}
