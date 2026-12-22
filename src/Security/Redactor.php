<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Security;

/**
 * Removes credentials from a text that leaves the application, and bounds it.
 */
final class Redactor
{
    private const int LIMIT = 2000;

    public static function clean(string $text): string
    {
        $text = preg_replace([
            // scheme://user:password@host
            '~(\w+://[^\s:/@]*):\S+@~',
            // password=..., "token": "..."
            '~(["\']?(?:[\w.-]*(?:password|passwd|secret|token|api[_-]?key|authorization))["\']?\s*(?:=>|[=:])\s*)("[^"]*"|\'[^\']*\'|(?:Bearer\s+|Basic\s+)?[^\s,;&]+)~i',
        ], ['$1:***@', '$1***'], $text) ?? '';

        return mb_strlen($text) > self::LIMIT ? mb_substr($text, 0, self::LIMIT).'…' : $text;
    }
}
