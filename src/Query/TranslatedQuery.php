<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

final readonly class TranslatedQuery
{
    /**
     * @param list<string>                                                                                                     $sql
     * @param array<int|string, list<int>>                                                                                     $parameters the positions of each DQL parameter in the SQL
     * @param list<array{entity: string, alias: string, filters: list<array{name: string, class: string, condition: string}>}> $entities
     */
    public function __construct(
        public array $sql,
        public array $parameters,
        public array $entities,
        public bool $select,
    ) {
    }
}
