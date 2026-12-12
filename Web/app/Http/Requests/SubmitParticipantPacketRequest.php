<?php

namespace App\Http\Requests;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Services\ProposalWorkflowService;
use Illuminate\Validation\Validator;

class SubmitParticipantPacketRequest extends ParticipantPacketRequest
{
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $scope = $this->route('participationScope');
                $workflows = app(ProposalWorkflowService::class);
                try {
                    $workflows->assertParticipantPresidentExists($scope);
                } catch (WorkflowAssignmentResolutionException $exception) {
                    rescue(fn () => $workflows->alertOsaAboutAssignmentFailure($scope->event, $exception));
                    $validator->errors()->add('submission', $exception->submitterMessage());
                }
            },
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge($this->commonRules(), [
            'delegate_count' => ['nullable', 'integer', 'min:0'],
            'ppa_softcopy' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'revision_responses' => ['nullable', 'array'],
            'revision_responses.*' => ['nullable', 'string', 'max:2000'],
            'returned_tasks_addressed' => ['nullable', 'boolean'],
        ]);
    }
}
