<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Jul6Art\DoctrineMcp\Tool\ToolException;

/**
 * First barrier of explain: only one SELECT goes through. It errs on the side of refusing.
 */
final class SelectGuard
{
    private const string WRITES = 'insert|update|delete|merge|replace|truncate|create|alter|drop|grant|revoke|call|do|copy|lock|into|analyze|analyse|commit|rollback|begin|set|vacuum|refresh|load|handler';

    /**
     * @throws ToolException
     */
    public static function check(string $sql): void
    {
        $code = self::withoutLiterals($sql);
        if (str_contains(rtrim($code, "; \t\r\n"), ';')) {
            throw self::refused('It contains several statements.');
        }
        if (1 !== preg_match('/^[\s(]*(select|with)\b/i', $code)) {
            throw self::refused('It does not start with SELECT or WITH.');
        }
        // "FOR UPDATE" and "FOR SHARE" lock rows: refused as well, by the word "update" and here.
        if (1 === preg_match('/(?<![.\w])('.self::WRITES.')\b(?!\s*\()/i', $code, $found) || 1 === preg_match('/\bfor\s+(?:no\s+key\s+|key\s+)?(share)\b/i', $code, $found)) {
            throw self::refused(\sprintf('It contains "%s".', strtoupper($found[1])));
        }
    }

    /**
     * Blanks the literals and the quoted names, so that a word in a text is not taken for an order.
     *
     * Databases disagree on where a literal ends and on what a comment is. Whatever they could read differently is refused:
     * a guess here would hide a statement.
     */
    private static function withoutLiterals(string $sql): string
    {
        if (1 === preg_match('/\\\\[\'"`]/', $sql)) {
            throw self::refused('It contains a backslash before a quote: send the value as a parameter.');
        }

        // One pass, from left to right: a quote inside another kind of quote opens nothing.
        $code = preg_replace('/\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|`[^`]*`/', ' x ', $sql) ?? throw self::refused('It cannot be read.');
        if (1 === preg_match('~--|/\*|#|\$\w*\$~', $code)) {
            throw self::refused('It contains a comment or a dollar-quoted text.');
        }

        return $code;
    }

    private static function refused(string $why): ToolException
    {
        return new ToolException('not_a_select', 'Only one SELECT can be explained. '.$why, 'Send a single SELECT, without a lock. To see a write, explain the SELECT with the same WHERE.');
    }
}
