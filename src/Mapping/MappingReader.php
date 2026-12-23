<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\DiscriminatorColumnMapping;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Mapping\ManyToManyOwningSideMapping;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Reads the mapping of every entity manager. The only class that knows Doctrine's metadata, which still changes from one
 * minor version to the next. Sends no SQL.
 */
final class MappingReader
{
    /**
     * @var list<EntityModel>|null
     */
    private ?array $entities = null;

    public function __construct(private readonly ManagerRegistry $registry)
    {
    }

    /**
     * Every entity of every entity manager, sorted by class.
     *
     * @return list<EntityModel>
     */
    public function all(): array
    {
        if (null !== $this->entities) {
            return $this->entities;
        }

        $entities = [];
        foreach ($this->registry->getManagers() as $name => $manager) {
            if (!$manager instanceof EntityManagerInterface) {
                continue;
            }
            $filters = $this->filters($manager);
            foreach (FreshMetadata::of($manager)->getMetadataFactory()->getAllMetadata() as $metadata) {
                if (!$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass) {
                    $entities[] = $this->entity((string) $name, $metadata, $filters, $manager);
                }
            }
        }
        usort($entities, static fn (EntityModel $a, EntityModel $b): int => [$a->class, $a->manager] <=> [$b->class, $b->manager]);

        return $this->entities = $entities;
    }

    /**
     * @param ClassMetadata<object>                    $metadata
     * @param list<array{name: string, class: string}> $filters
     */
    private function entity(string $manager, ClassMetadata $metadata, array $filters, EntityManagerInterface $entityManager): EntityModel
    {
        $callbacks = [];
        foreach ($metadata->lifecycleCallbacks as $event => $methods) {
            foreach ($methods as $method) {
                $callbacks[] = ['event' => $event, 'method' => $method];
            }
        }
        $listeners = [];
        foreach ($metadata->entityListeners as $event => $declared) {
            foreach ($declared as $listener) {
                $listeners[] = ['event' => $event, 'class' => $listener['class'], 'method' => $listener['method']];
            }
        }

        return new EntityModel(
            class: $metadata->getName(),
            manager: $manager,
            table: (string) self::table($metadata),
            fields: array_values(array_map(fn (FieldMapping $field): FieldModel => $this->field($field, $metadata), $metadata->fieldMappings)),
            associations: array_values(array_map($this->association(...), $metadata->associationMappings)),
            indexes: $this->indexes($metadata),
            inheritance: $this->inheritance($metadata),
            callbacks: $callbacks,
            listeners: $listeners,
            filters: $filters,
            repository: $metadata->customRepositoryClassName,
            readOnly: $metadata->isReadOnly,
            file: $metadata->getReflectionClass()->getFileName() ?: null,
            tables: $this->tables($metadata, $entityManager),
        );
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return list<TableName>
     */
    private function tables(ClassMetadata $metadata, EntityManagerInterface $manager): array
    {
        $tables = [self::table($metadata)];
        if ($metadata->isInheritanceTypeJoined()) {
            foreach ($metadata->parentClasses as $parent) {
                $tables[] = self::table($manager->getClassMetadata($parent));
            }
        }
        foreach ($metadata->associationMappings as $association) {
            if ($association instanceof ManyToManyOwningSideMapping) {
                $tables[] = new TableName($association->joinTable->name, $association->joinTable->schema, $association->joinTable->quoted ?? false);
            }
        }

        return $tables;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function table(ClassMetadata $metadata): TableName
    {
        return new TableName($metadata->table['name'], $metadata->table['schema'] ?? null, $metadata->table['quoted'] ?? false);
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function field(FieldMapping $field, ClassMetadata $metadata): FieldModel
    {
        $enum = $field->enumType;
        $default = $field->options['default'] ?? $field->default ?? null;

        return new FieldModel(
            property: $field->fieldName,
            column: $field->columnName,
            type: $field->type,
            typeClass: Type::hasType($field->type) ? Type::getType($field->type)::class : null,
            nullable: $field->nullable ?? false,
            id: $metadata->isIdentifier($field->fieldName),
            unique: $field->unique ?? false,
            length: $field->length,
            precision: $field->precision,
            scale: $field->scale,
            enum: $enum,
            enumCases: null !== $enum && is_subclass_of($enum, \BackedEnum::class) ? array_map(static fn (\BackedEnum $case): int|string => $case->value, $enum::cases()) : [],
            default: \is_scalar($default) ? $default : null,
            version: $metadata->versionField === $field->fieldName,
            insertable: !($field->notInsertable ?? false),
            updatable: !($field->notUpdatable ?? false),
            declaredIn: $field->originalClass ?? $field->inherited ?? $field->declared,
        );
    }

    private function association(AssociationMapping $association): AssociationModel
    {
        $columns = match (true) {
            $association instanceof ToOneOwningSideMapping => array_map(self::joinColumn(...), $association->joinColumns),
            $association instanceof ManyToManyOwningSideMapping => array_map(
                static fn (JoinColumnMapping $column): array => self::joinColumn($column) + ['table' => $association->joinTable->name],
                [...$association->joinTable->joinColumns, ...$association->joinTable->inverseJoinColumns],
            ),
            default => [],
        };

        return new AssociationModel(
            property: $association->fieldName,
            kind: match (true) {
                $association->isOneToOne() => 'one_to_one',
                $association->isManyToOne() => 'many_to_one',
                $association->isOneToMany() => 'one_to_many',
                default => 'many_to_many',
            },
            target: $association->targetEntity,
            owning: $association->isOwningSide(),
            otherSide: $association->isOwningSide() ? ($association->inversedBy ?? null) : ($association->mappedBy ?? null),
            joinColumns: array_values($columns),
            joinTable: $association instanceof ManyToManyOwningSideMapping ? $association->joinTable->name : null,
            cascade: array_values($association->cascade),
            orphanRemoval: $association->orphanRemoval,
            fetch: match ($association->fetch) {
                ClassMetadata::FETCH_EAGER => 'eager',
                ClassMetadata::FETCH_EXTRA_LAZY => 'extra_lazy',
                default => 'lazy',
            },
            id: $association->id ?? false,
            declaredIn: $association->inherited ?? $association->declared,
        );
    }

    /**
     * @return array{column: string, references: string, nullable: bool, on_delete?: string}
     */
    private static function joinColumn(JoinColumnMapping $column): array
    {
        return ['column' => $column->name, 'references' => $column->referencedColumnName, 'nullable' => $column->nullable ?? true]
            + (null === $column->onDelete ? [] : ['on_delete' => $column->onDelete]);
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return list<array{columns: list<string>, name?: string, unique: bool}>
     */
    private function indexes(ClassMetadata $metadata): array
    {
        $indexes = [];
        foreach (['indexes' => false, 'uniqueConstraints' => true] as $key => $unique) {
            foreach ($metadata->table[$key] ?? [] as $name => $index) {
                // Declared on columns or on properties, one or the other.
                $columns = $index['columns'] ?? array_map($metadata->getColumnName(...), $index['fields'] ?? []);
                $indexes[] = ['columns' => array_values($columns), 'unique' => $unique] + (\is_string($name) ? ['name' => $name] : []);
            }
        }

        return $indexes;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array{strategy: string, root: string, column?: string, values?: array<int|string, string>}|null
     */
    private function inheritance(ClassMetadata $metadata): ?array
    {
        if ($metadata->isInheritanceTypeNone()) {
            return null;
        }

        return ['strategy' => $metadata->isInheritanceTypeSingleTable() ? 'single_table' : 'joined', 'root' => $metadata->rootEntityName]
            + ($metadata->discriminatorColumn instanceof DiscriminatorColumnMapping ? ['column' => $metadata->discriminatorColumn->name] : [])
            + ['values' => $metadata->discriminatorMap];
    }

    /**
     * @return list<array{name: string, class: string}>
     */
    private function filters(EntityManagerInterface $manager): array
    {
        $filters = [];
        foreach ($manager->getFilters()->getEnabledFilters() as $name => $filter) {
            $filters[] = ['name' => (string) $name, 'class' => $filter::class];
        }

        return $filters;
    }
}
