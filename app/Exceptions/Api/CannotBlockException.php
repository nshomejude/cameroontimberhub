<?php

namespace App\Exceptions\Api;

/** Refused block: self-block or a staff account. 422 `cannot_block`. */
class CannotBlockException extends ApiException
{
    public function __construct(string $reason = 'This user cannot be blocked.')
    {
        parent::__construct(422, 'cannot_block', $reason);
    }
}
