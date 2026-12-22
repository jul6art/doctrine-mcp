<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class ListEntitiesTool implements ToolInterface
{
    public function __construct(
        private MappingReader $reader,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::LIST_ENTITIES;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $query = $input->text('query');
        $limit = $input->count('limit', 50, 200);
        $entities = array_values(array_filter(
            $this->reader->all(),
            static fn (EntityModel $entity): bool => null === $query || false !== stripos($entity->class, $query) || false !== stripos($entity->table, $query),
        ));
        $several = 1 < \count(array_unique(array_map(static fn (EntityModel $entity): string => $entity->manager, $entities)));

        return new ToolResult(
            [
                'total' => \count($entities),
                'entities' => array_map(static fn (EntityModel $entity): array => [
                    'entity' => $entity->class,
                    'table' => $entity->table,
                    'fields' => \count($entity->fields),
                    'relations' => \count($entity->associations),
                ] + ($several ? ['manager' => $entity->manager] : []), \array_slice($entities, 0, $limit)),
            ],
            hints: match (true) {
                [] === $entities => [null === $query ? 'This project maps no entity.' : 'Nothing matches: call it again without "query".'],
                \count($entities) > $limit => ['Narrow the list with "query".'],
                default => [],
            },
            truncated: \count($entities) > $limit,
        );
    }
}
