<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

/**
 * A refusal the agent can act on: a stable code, what happened, and what to do.
 */
final class ToolException extends \RuntimeException
{
    /**
     * @param string               $errorCode stable, part of the public contract
     * @param array<string, mixed> $untrusted what the application or the database said, kept apart from our own words
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly string $hint,
        public readonly array $untrusted = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
