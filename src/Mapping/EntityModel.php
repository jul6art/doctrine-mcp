<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

/**
 * An entity as this package sees it. No Doctrine type leaves MappingReader.
 */
final readonly class EntityModel
{
    /**
     * @param class-string                                                                                    $class
     * @param list<FieldModel>                                                                                $fields
     * @param list<AssociationModel>                                                                          $associations
     * @param list<array{columns: list<string>, name?: string, unique: bool}>                                 $indexes
     * @param array{strategy: string, root: string, column?: string, values?: array<int|string, string>}|null $inheritance
     * @param list<array{event: string, method: string}>                                                      $callbacks
     * @param list<array{event: string, class: string, method: string}>                                       $listeners
     * @param list<array{name: string, class: string}>                                                        $filters      the SQL filters enabled in the entity manager
     * @param list<TableName>                                                                                 $tables       its own, those of its parents when they are joined, and its join tables
     */
    public function __construct(
        public string $class,
        public string $manager,
        public string $table,
        public array $fields,
        public array $associations,
        public array $indexes = [],
        public ?array $inheritance = null,
        public array $callbacks = [],
        public array $listeners = [],
        public array $filters = [],
        public ?string $repository = null,
        public bool $readOnly = false,
        public ?string $file = null,
        public array $tables = [],
    ) {
    }

    public function shortName(): string
    {
        return ltrim(strrchr($this->class, '\\') ?: $this->class, '\\');
    }

    public function field(string $property): ?FieldModel
    {
        return array_find($this->fields, static fn (FieldModel $field): bool => $field->property === $property);
    }
}
