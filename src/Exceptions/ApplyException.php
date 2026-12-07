<?php

namespace Kindaw\Modboard\Exceptions;

/**
 * A problem on the apply path (Wings, server state, scan, apply, adopt). The message comes from
 * lang/en/apply.php (errors.*). It is a ModboardException, so callers can catch either.
 */
class ApplyException extends ModboardException
{
    /** @param array<string, scalar|null> $params */
    public function __construct(string $key, array $params = [], ?\Throwable $previous = null)
    {
        parent::__construct('modboard::apply.errors.'.$key, $params, $previous);
    }
}
