<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

final readonly class TranslatedQuery
{
    /**
     * @param list<string>                                                                                                                             $sql
     * @param array<int|string, list<int>>                                                                                                             $parameters the positions of each DQL parameter in the SQL
     * @param list<array{entity: class-string, alias: string, filters: list<array{name: string, class: string, condition: string, resolved?: false}>}> $entities
     * @param list<array{name: string, class: string, enabled: bool, would_add?: list<array{alias: string, condition: string, resolved?: false}>}>     $notApplied the filters that leave no trace in the SQL
     */
    public function __construct(
        public array $sql,
        public array $parameters,
        public array $entities,
        public bool $select,
        public array $notApplied = [],
    ) {
    }

    /**
     * @return list<string> what the reader must know about the filters that are not in the SQL
     */
    public function leftOut(): array
    {
        $hints = [];
        $off = array_column(array_filter($this->notApplied, static fn (array $filter): bool => !$filter['enabled'] && isset($filter['would_add'])), 'name');
        if ([] !== $off) {
            $hints[] = 'Filters that exist but are not enabled here, so not in this SQL: '.implode(', ', $off).'. If the application enables them during a request, this SQL returns rows that it hides.';
        }
        $silent = array_column(array_filter($this->notApplied, static fn (array $filter): bool => !isset($filter['would_add'])), 'name');
        if ([] !== $silent) {
            $hints[] = 'These filters add nothing here: '.implode(', ', $silent).'. Either they do not concern these entities, or they wait for a value that is only set during a request: read their class to know.';
        }

        return $hints;
    }
}
