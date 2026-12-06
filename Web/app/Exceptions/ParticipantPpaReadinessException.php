<?php

namespace App\Exceptions;

use DomainException;

class ParticipantPpaReadinessException extends DomainException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors, array $labels)
    {
        parent::__construct('Complete the following before participant packet submission: '.implode(', ', $labels).'.');
    }
}
