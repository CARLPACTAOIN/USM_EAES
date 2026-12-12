<?php

namespace App\Exceptions;

use DomainException;

class WorkflowAssignmentResolutionException extends DomainException
{
    public function __construct(
        string $message,
        public readonly string $roleKey,
        public readonly string $roleLabel,
        public readonly string $stepKey,
        public readonly string $stepTitle,
        public readonly ?string $scopeName = null,
    ) {
        parent::__construct($message);
    }

    /** What the submitter reads: which reviewer is missing, where, and what happens next (F-037). */
    public function submitterMessage(): string
    {
        $where = filled($this->scopeName) ? " for {$this->scopeName}" : '';

        return "Not submitted. No active {$this->roleLabel}{$where} is assigned to “{$this->stepTitle}”. "
            .'Your draft is unchanged and OSA has been notified. Submit again once a reviewer is assigned.';
    }
}
