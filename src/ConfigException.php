<?php

declare(strict_types=1);

namespace AfasTest;

use RuntimeException;

final class ConfigException extends RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
