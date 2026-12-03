<?php

namespace Kindaw\Modboard\Exceptions;

use RuntimeException;

/**
 * A problem to show the user as-is. The message comes from lang/en/strings.php (errors.*),
 * or from any other Modboard lang file when the key is a full one ("modboard::apply.errors.…").
 */
class ModboardException extends RuntimeException
{
    /** @param array<string, scalar|null> $params */
    public function __construct(public readonly string $key, public readonly array $params = [], ?\Throwable $previous = null)
    {
        $line = str_contains($key, '::') ? $key : 'modboard::strings.errors.'.$key;
        parent::__construct((string) __($line, $params), 0, $previous);
    }
}
