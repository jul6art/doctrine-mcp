<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

final readonly class ToolResult
{
    /**
     * @param array<string, mixed> $data      what the tool established
     * @param array<string, mixed> $untrusted what the application or the database produced
     * @param list<string>         $hints
     */
    public function __construct(
        public array $data,
        public array $untrusted = [],
        public array $hints = [],
        public bool $truncated = false,
    ) {
    }
}
