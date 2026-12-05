<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

class EvaluationAnswers
{
    /**
     * Each question type is answered in its own field: ratings in section_scores, text in text_answers.
     */
    public static function validator(Request $request, Event $event): ValidatorInstance
    {
        $fields = [
            'section_scores' => EventEvaluationForm::likertMapForEvent($event),
            'text_answers' => EventEvaluationForm::openEndedMapForEvent($event),
        ];
        $rules = [];
        $attributes = [];

        foreach ($fields as $field => $questions) {
            foreach ($questions as $key => $question) {
                $rules["{$field}.{$key}"] = [
                    $question['required'] ? 'required' : 'nullable',
                    ...($field === 'section_scores'
                        ? ['integer', 'min:'.$question['scale_min'], 'max:'.$question['scale_max']]
                        : ['string', 'max:'.EvaluationQuestions::TEXT_ANSWER_MAX]),
                ];
                $attributes["{$field}.{$key}"] = '"'.$question['label'].'"';
            }
        }

        $validator = Validator::make($request->all(), $rules, [], $attributes);
        $validator->after(function (ValidatorInstance $validator) use ($request, $event, $fields): void {
            foreach ($fields as $field => $questions) {
                foreach (array_diff_key((array) $request->input($field, []), $questions) as $key => $ignored) {
                    $validator->errors()->add("{$field}.{$key}", 'This evaluation question does not belong to this event.');
                }
            }

            $answers = self::collect($request, $event);
            if ($validator->errors()->isEmpty()
                && $answers['section_scores'] === [] && $answers['text_answers'] === [] && blank($request->input('open_comment'))) {
                $validator->errors()->add('section_scores', 'Answer at least one question before submitting.');
            }
        });

        return $validator;
    }

    /**
     * @return array{section_scores: array<string, mixed>, text_answers: array<string, mixed>}
     */
    public static function collect(Request $request, Event $event): array
    {
        $answers = fn (string $field, array $questions): array => collect((array) $request->input($field, []))
            ->only(array_keys($questions))
            ->filter(fn (mixed $answer): bool => filled($answer))
            ->all();

        return [
            'section_scores' => $answers('section_scores', EventEvaluationForm::likertMapForEvent($event)),
            'text_answers' => $answers('text_answers', EventEvaluationForm::openEndedMapForEvent($event)),
        ];
    }
}
