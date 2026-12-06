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
}
