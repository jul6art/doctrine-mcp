<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

final readonly class TranslatedQuery
{
    /**
     * @param list<string>                                                                                                                                                  $sql
     * @param array<int|string, list<int>>                                                                                                                                  $parameters the positions of each DQL parameter in the SQL
     * @param list<array{entity: class-string, alias: string, filters: list<array{name: string, class: string, condition: string, resolved?: false, enabled_by?: string}>}> $entities
     * @param list<array{name: string, class: string, enabled: bool, would_add?: list<array{alias: string, condition: string, resolved?: false}>}>                          $notApplied the filters that leave no trace in the SQL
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
     * @return list<string> what the reader must know about the filters: those that are not in the SQL, and those that the application does not enable itself
     */
    public function filterHints(): array
    {
        $hints = [];
        $given = [];
        foreach ($this->entities as $entity) {
            foreach ($entity['filters'] as $filter) {
                if (isset($filter['enabled_by'])) {
                    $given[$filter['name']] = $filter['name'];
                }
            }
        }
        if ([] !== $given) {
            $hints[] = 'The configuration of doctrine-mcp (doctrine_mcp.filters) enables: '.implode(', ', $given).'. A request of the application may use another value, or leave the filter off.';
        }
        $off = $this->named(static fn (array $filter): bool => !$filter['enabled'] && isset($filter['would_add']));
        if ('' !== $off) {
            $hints[] = 'Filters that exist but are not enabled here, so not in this SQL: '.$off.'. If the application enables them during a request, this SQL returns rows that it hides.';
        }
        $silent = $this->named(static fn (array $filter): bool => !isset($filter['would_add']));
        if ('' !== $silent) {
            $hints[] = 'These filters add nothing here: '.$silent.'. Either they do not concern these entities, or they wait for a value that is only set during a request: read their class to know.';
        }

        return $hints;
    }

    /**
     * With its class: a filter is declared in the configuration of Doctrine, and nothing in the mapping leads to it.
     *
     * @param \Closure(array{name: string, class: string, enabled: bool, would_add?: list<array{alias: string, condition: string, resolved?: false}>}): bool $which
     */
    private function named(\Closure $which): string
    {
        return implode(', ', array_map(static fn (array $filter): string => \sprintf('%s (%s)', $filter['name'], $filter['class']), array_filter($this->notApplied, $which)));
    }
}
