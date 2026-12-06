<?php

namespace App\Exceptions;

use RuntimeException;

/** A ledger entry was refused; $reason is the machine-readable code the API returns. */
class LedgerRejected extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    /** A plain-English explanation for people (the API returns the code). */
    public function describe(): string
    {
        return match ($this->reason) {
            'invalid_note' => 'A note is required (up to 500 characters).',
            'invalid_minutes' => 'The time must be a non-zero amount (adding time must be positive).',
            'invalid_date' => 'That is not a valid date.',
            'future' => 'The date cannot be in the future.',
            'project_not_allowed' => 'You are not assigned to that project (or it is archived).',
            'would_go_negative' => 'That would take the day below zero for this project.',
            'reverses_unknown' => 'That entry could not be found.',
            'already_reversed' => 'That entry has already been undone.',
            'cannot_reverse_reversal' => 'An undo cannot be undone. Add a new entry instead.',
            default => 'That entry could not be saved.',
        };
    }
}
