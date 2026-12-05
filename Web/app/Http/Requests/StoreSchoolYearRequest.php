<?php

namespace App\Http\Requests;

use App\Models\SchoolYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSchoolYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Super Admin (OSA)') === true;
    }

    public function rules(): array
    {
        $uniqueLabel = Rule::unique('school_years', 'label');

        if ($schoolYear = $this->schoolYear()) {
            $uniqueLabel->ignore($schoolYear);
        }

        return [
            'label' => ['bail', 'required', 'string', 'regex:/\A[0-9]{4}-[0-9]{4}\z/', $uniqueLabel],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            [$first, $second] = explode('-', $this->input('label'));

            if ((int) $second !== (int) $first + 1 || $first === '0000') {
                $validator->errors()->add('label', 'Enter two consecutive years, such as 2026-2027.');

                return;
            }

            foreach (['starts_on', 'ends_on'] as $field) {
                $year = substr($this->input($field), 0, 4);

                if ($year !== $first && $year !== $second) {
                    $validator->errors()->add($field, 'The date must fall within the years in the label.');
                }
            }

            if ($validator->errors()->isEmpty() && SchoolYear::overlaps(
                $this->input('starts_on'), $this->input('ends_on'), $this->schoolYear()
            )) {
                $validator->errors()->add('starts_on', 'These dates overlap another School Year.');
            }
        }];
    }

    protected function schoolYear(): ?SchoolYear
    {
        return null;
    }
}
