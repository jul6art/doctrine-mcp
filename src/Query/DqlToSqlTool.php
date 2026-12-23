<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class DqlToSqlTool implements ToolInterface
{
    public function __construct(
        private DqlTranslator $translator,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::DQL_TO_SQL;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $query = $this->translator->translate($input->requiredText('dql'), $input->text('manager'));
        $filtered = array_values(array_filter($query->entities, static fn (array $entity): bool => [] !== $entity['filters']));

        $hints = [];
        if ([] !== $filtered) {
            $hints[] = 'SQL filters are active: the conditions they add are not written in the DQL, and rows are left out.';
        }
        $hints = [...$hints, ...$query->filterHints()];
        if (!$query->select) {
            $hints[] = 'A bulk UPDATE or DELETE runs no lifecycle callback and no Doctrine listener, and leaves the entities already loaded unchanged.';
        }

        return new ToolResult(
            [
                'sql' => 1 === \count($query->sql) ? $query->sql[0] : $query->sql,
                // The names the DQL expects, with their positions among the "?" of the SQL.
                'parameters' => [] === $query->parameters ? new \stdClass() : $query->parameters,
                'entities' => array_map(static fn (array $entity): array => ['entity' => $entity['entity'], 'alias' => $entity['alias']], $query->entities),
            ] + ([] === $filtered ? [] : ['sql_filters' => $filtered])
            + ([] === $query->notApplied ? [] : ['filters_not_applied' => $query->notApplied]),
            hints: $hints,
        );
    }
}
