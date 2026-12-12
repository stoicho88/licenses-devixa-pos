<?php

declare(strict_types=1);

namespace Devixa\License;

/** A refusal with an HTTP status and a message the POS / agent can show as it is (Bulgarian). */
final class ApiError extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message, public readonly string $reason = 'error')
    {
        parent::__construct($message, $status);
    }
}
