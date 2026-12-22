<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Schema;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\SchemaDiff;
use Doctrine\DBAL\Schema\Sequence;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Jul6Art\DoctrineMcp\Query\Managers;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class SchemaDriftTool implements ToolInterface
{
    private const int LIMIT = 200;

    public function __construct(
        private Managers $managers,
        private ?DependencyFactory $migrations = null,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::SCHEMA_DRIFT;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $manager = $this->managers->get($this->managers->name($input->text('manager')));
        // In the order of the files on the disk otherwise: the same drift has to give the same answer everywhere.
        $metadata = $manager->getMetadataFactory()->getAllMetadata();
        usort($metadata, static fn (ClassMetadata $a, ClassMetadata $b): int => $a->getTableName() <=> $b->getTableName());
        $mapped = new SchemaTool($manager)->getSchemaFromMetadata($metadata);
        $schemaManager = $manager->getConnection()->createSchemaManager();
        $diff = $schemaManager->createComparator()->compareSchemas($schemaManager->introspectSchema(), $mapped);

        $differences = array_values(array_unique([...$this->tables($diff), ...$this->columns($diff), ...$this->sequences($diff)]));

        return new ToolResult(
            ['in_sync' => [] === $differences, 'total' => \count($differences), 'differences' => \array_slice($differences, 0, self::LIMIT)],
            hints: [] === $differences ? [] : ['Call pending_migrations, if the project has it: the difference may already be written. Otherwise the project generates a migration. Never fix a schema by hand.'],
            truncated: \count($differences) > self::LIMIT,
        );
    }

    /**
     * @return iterable<string>
     */
    private function tables(SchemaDiff $diff): iterable
    {
        foreach ($diff->getCreatedTables() as $table) {
            yield \sprintf('Table "%s" is mapped but missing from the database.', self::table($table));
        }

        // Its own table is not mapped, and that is normal.
        $storage = $this->migrations?->getConfiguration()->getMetadataStorageConfiguration();
        $ignored = $storage instanceof TableMetadataStorageConfiguration ? $storage->getTableName() : null;
        foreach ($diff->getDroppedTables() as $table) {
            if (self::table($table) !== $ignored) {
                yield \sprintf('Table "%s" exists in the database but no entity maps it.', self::table($table));
            }
        }
    }

    /**
     * @return iterable<string>
     */
    private function columns(SchemaDiff $diff): iterable
    {
        foreach ($diff->getAlteredTables() as $altered) {
            $table = self::table($altered->getOldTable());
            foreach ($altered->getAddedColumns() as $column) {
                yield \sprintf('Column "%s.%s" (%s) is mapped but missing from the database.', $table, self::column($column), self::type($column));
            }
            foreach ($altered->getDroppedColumns() as $column) {
                yield \sprintf('Column "%s.%s" exists in the database but is not mapped.', $table, self::column($column));
            }
            foreach ($altered->getChangedColumns() as $change) {
                yield \sprintf('Column "%s.%s" differs: %s.', $table, self::column($change->getOldColumn()), implode(', ', array_keys(array_filter([
                    'name' => $change->hasNameChanged(),
                    'type' => $change->hasTypeChanged(),
                    'length' => $change->hasLengthChanged(),
                    'precision' => $change->hasPrecisionChanged(),
                    'scale' => $change->hasScaleChanged(),
                    'nullability' => $change->hasNotNullChanged(),
                    'default' => $change->hasDefaultChanged(),
                    'auto-increment' => $change->hasAutoIncrementChanged(),
                    'comment' => $change->hasCommentChanged(),
                ]))) ?: 'platform options');
            }
            foreach ($altered->getAddedIndexes() as $index) {
                yield \sprintf('Index "%s" on "%s" (%s) is mapped but missing from the database.', $index->getObjectName()->getIdentifier()->getValue(), $table, self::indexed($index));
            }
            foreach ($altered->getDroppedIndexes() as $index) {
                yield \sprintf('Index "%s" on "%s" (%s) exists in the database but is not mapped.', $index->getObjectName()->getIdentifier()->getValue(), $table, self::indexed($index));
            }
            foreach ($altered->getIndexRenames() as $rename) {
                yield \sprintf('Index "%s" on "%s" should be named "%s".', $rename->getOldName()->getIdentifier()->getValue(), $table, $rename->getNewIndex()->getObjectName()->getIdentifier()->getValue());
            }
            foreach ($altered->getAddedForeignKeys() as $key) {
                yield \sprintf('Foreign key on "%s" (%s) is mapped but missing from the database, or different.', $table, self::referencing($key));
            }
            foreach ($altered->getDroppedForeignKeyConstraintNames() as $name) {
                yield \sprintf('Foreign key "%s" on "%s" exists in the database but is not mapped, or is different.', $name->getIdentifier()->getValue(), $table);
            }
        }
    }

    /**
     * @return iterable<string>
     */
    private function sequences(SchemaDiff $diff): iterable
    {
        foreach ($diff->getCreatedSequences() as $sequence) {
            yield \sprintf('Sequence "%s" is mapped but missing from the database.', self::sequence($sequence));
        }
        foreach ($diff->getAlteredSequences() as $sequence) {
            yield \sprintf('Sequence "%s" differs.', self::sequence($sequence));
        }
        foreach ($diff->getDroppedSequences() as $sequence) {
            yield \sprintf('Sequence "%s" exists in the database but is not mapped.', self::sequence($sequence));
        }
    }

    private static function table(Table $table): string
    {
        return str_replace('"', '', $table->getObjectName()->toString());
    }

    private static function column(Column $column): string
    {
        return $column->getObjectName()->getIdentifier()->getValue();
    }

    private static function sequence(Sequence $sequence): string
    {
        return str_replace('"', '', $sequence->getObjectName()->toString());
    }

    private static function type(Column $column): string
    {
        return Type::getTypeRegistry()->lookupName($column->getType());
    }

    private static function indexed(Index $index): string
    {
        return implode(', ', array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->getIdentifier()->getValue(), $index->getIndexedColumns()));
    }

    private static function referencing(ForeignKeyConstraint $key): string
    {
        return implode(', ', array_map(static fn (UnqualifiedName $name): string => $name->getIdentifier()->getValue(), $key->getReferencingColumnNames()));
    }
}
