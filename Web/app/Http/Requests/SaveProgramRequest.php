<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Super Admin (OSA)') === true;
    }

    public function rules(): array
    {
        $program = $this->route('program');

        return [
            'department_id' => [
                'required', 'uuid', 'exists:departments,id',
                ...($program ? [Rule::in([$program->department_id])] : []),
            ],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required', 'string', 'max:20',
                Rule::unique('programs', 'code')
                    ->where('department_id', $this->input('department_id'))
                    ->ignore($program?->id),
            ],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => str((string) $this->input('code'))->trim()->upper()->toString(),
            'status' => $this->input('status') ?: 'active',
        ]);
    }
}
