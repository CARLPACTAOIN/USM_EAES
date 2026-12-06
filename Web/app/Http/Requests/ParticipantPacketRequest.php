<?php

namespace App\Http\Requests;

use App\Services\ParticipationScopeService;
use Illuminate\Foundation\Http\FormRequest;

abstract class ParticipantPacketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $event = $this->route('event');
        $scope = $this->route('participationScope');

        abort_unless($scope?->event_id === $event?->id, 404);

        if (! $this->user()) {
            return false;
        }

        $scopes = app(ParticipationScopeService::class);
        if (! $scope->isParticipant()) {
            abort_if($scopes->canManageScope($this->user(), $scope), 422, 'Participant packets can only be created for invited participant scopes.');

            return false;
        }

        return $scopes->canManageScope($this->user(), $scope, forParticipantPpa: true);
    }

    protected function getRedirectUrl(): string
    {
        return route('dashboard.events.participant-scopes.edit', [$this->route('event'), $this->route('participationScope')]).'#participant-submit';
    }

    /**
     * Common validation rules shared between draft and submission.
     *
     * @return array<string, array<int, string>>
     */
    protected function commonRules(): array
    {
        return [
            'proponent_name' => ['nullable', 'string', 'max:255'],
            'proponent_position' => ['nullable', 'string', 'max:255'],
            'proponent_organization' => ['nullable', 'string', 'max:255'],
            'proponent_email' => ['nullable', 'email', 'max:255'],
            'proponent_contact_number' => ['nullable', 'string', 'max:50'],
            'beneficiaries' => ['nullable', 'string', 'max:1000'],
            'source_of_fund' => ['nullable', 'string', 'max:255'],
            'budget_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'budget_breakdown' => ['nullable', 'array', 'list'],
            'budget_breakdown.*' => ['array:item,amount,notes'],
            'budget_breakdown.*.item' => ['nullable', 'string', 'max:255'],
            'budget_breakdown.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'budget_breakdown.*.notes' => ['nullable', 'string', 'max:1000'],
            'rationale' => ['nullable', 'string', 'max:2000'],
            'specific_objectives' => ['nullable', 'string', 'max:4000'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ];
    }
}
