<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

/**
 * Hides the literals of a plan. MySQL and MariaDB read a table of one row while they plan, and write what they found in
 * the conditions: "q.x = 'alice@example.com'". Nothing tells that value from one written in the query, so all of them go.
 */
final class PlanCleaner
{
    /**
     * Names of the schema and estimates that MySQL writes as text.
     */
    private const array KEPT = [
        'table_name', 'schema_name', 'index_name', 'key', 'possible_keys', 'used_key_parts', 'used_columns', 'key_length', 'filtered', 'data_read_per_join',
        'query_cost', 'read_cost', 'eval_cost', 'prefix_cost', 'sort_cost',
        'Schema', 'Relation Name', 'Index Name', 'Alias',
    ];

    public static function clean(mixed $plan): mixed
    {
        if (\is_string($plan)) {
            return self::text($plan);
        }
        if (!\is_array($plan)) {
            return $plan;
        }

        $clean = [];
        foreach ($plan as $key => $value) {
            $clean[$key] = \in_array($key, self::KEPT, true) ? $value : self::clean($value);
        }

        return $clean;
    }

    private static function text(string $text): string
    {
        // From the first quote to the last: MySQL does not escape a quote inside a value, so no pair can be trusted.
        $text = preg_replace("/'.*'/s", "'?'", $text) ?? '';

        // A number, but not the one of a name: t1, idx_2.
        return preg_replace('/(?<![\w`$.])\d[\w.]*/', '?', $text) ?? '';
    }
}
