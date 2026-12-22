<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class FindColumnTool implements ToolInterface
{
    private const int LIMIT = 50;

    public function __construct(
        private MappingReader $reader,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::FIND_COLUMN;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $column = $input->requiredText('column');
        $table = $input->text('table');

        $matches = [];
        foreach ($this->reader->all() as $entity) {
            foreach ($this->columns($entity) as $match) {
                if (self::same($match['column'], $column) && (null === $table || self::same($match['table'], $table))) {
                    // A child entity repeats the columns it inherits.
                    $matches[$match['table'].'.'.$match['property'].'.'.$match['declared_in']] ??= $match;
                }
            }
        }

        return new ToolResult(
            ['matches' => \array_slice(array_values($matches), 0, self::LIMIT)],
            hints: match (true) {
                [] !== $matches => [],
                null !== $table => ['Nothing matches: call it again without "table".'],
                default => ['No entity maps this column. It may belong to a table that Doctrine does not know.'],
            },
            truncated: \count($matches) > self::LIMIT,
        );
    }

    /**
     * @return iterable<array{column: string, table: string, entity: string, property: string, kind: string, declared_in: string}>
     */
    private function columns(EntityModel $entity): iterable
    {
        foreach ($entity->fields as $field) {
            yield ['column' => $field->column, 'table' => $entity->table, 'entity' => $entity->class, 'property' => $field->property, 'kind' => 'field', 'declared_in' => $field->declaredIn ?? $entity->class];
        }
        foreach ($entity->associations as $association) {
            foreach ($association->joinColumns as $joinColumn) {
                yield ['column' => $joinColumn['column'], 'table' => $association->joinTable ?? $entity->table, 'entity' => $entity->class, 'property' => $association->property, 'kind' => $association->kind, 'declared_in' => $association->declaredIn ?? $entity->class];
            }
        }
        if (isset($entity->inheritance['column'])) {
            yield ['column' => $entity->inheritance['column'], 'table' => $entity->table, 'entity' => $entity->inheritance['root'], 'property' => '', 'kind' => 'discriminator', 'declared_in' => $entity->inheritance['root']];
        }
    }

    private static function same(string $a, string $b): bool
    {
        return 0 === strcasecmp(trim($a, '`"'), trim($b, '`"'));
    }
}
