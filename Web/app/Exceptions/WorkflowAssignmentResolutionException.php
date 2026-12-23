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
        /** @var list<self> Every unresolved step of the same submission, when there is more than one. */
        public readonly array $all = [],
    ) {
        parent::__construct($message);
    }

    /** @param non-empty-list<self> $failures */
    public static function combine(array $failures): self
    {
        if (count($failures) === 1) {
            return $failures[0];
        }

        $first = $failures[0];

        return new self(
            implode(' ', array_map(fn (self $failure): string => $failure->getMessage(), $failures)),
            $first->roleKey, $first->roleLabel, $first->stepKey, $first->stepTitle, $first->scopeName, $failures,
        );
    }

    /** @return non-empty-list<self> */
    public function failures(): array
    {
        return $this->all ?: [$this];
    }

    /** What the submitter reads: which reviewer is missing, where, and what happens next (F-037). */
    public function submitterMessage(): string
    {
        if (count($this->failures()) > 1) {
            $missing = array_map(
                fn (self $failure): string => $failure->roleLabel
                    .(filled($failure->scopeName) ? " for {$failure->scopeName}" : '')." (“{$failure->stepTitle}”)",
                $this->failures(),
            );

            return 'Not submitted. '.count($missing).' reviewers are not assigned yet: '.implode('; ', $missing).'. '
                .'Your draft is unchanged and OSA has been notified. Submit again once they are assigned.';
        }

        $where = filled($this->scopeName) ? " for {$this->scopeName}" : '';

        return "Not submitted. No active {$this->roleLabel}{$where} is assigned to “{$this->stepTitle}”. "
            .'Your draft is unchanged and OSA has been notified. Submit again once a reviewer is assigned.';
    }
}
