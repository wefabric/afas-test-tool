<?php

declare(strict_types=1);

namespace AfasTest;

final readonly class ActionResult
{
    /**
     * @param array<string, mixed> $data
     * @param list<array{method: string, url: string, status: ?int, durationMs: int, note: ?string}> $trace
     * @param list<string> $warnings
     */
    public function __construct(
        public string $action,
        public array $data,
        public array $trace,
        public array $warnings = [],
        public ?AfasException $error = null,
    ) {
    }

    public function succeeded(): bool
    {
        return $this->error === null;
    }
}
