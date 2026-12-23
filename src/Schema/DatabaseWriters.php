<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\TableName;
use Jul6Art\DoctrineMcp\Security\Redactor;

/**
 * What the database itself writes in the tables of an entity: the actions of its foreign keys and the triggers. PHP sees
 * nothing of it. Reads the catalog, never a table of the application.
 */
final readonly class DatabaseWriters
{
    /**
     * Seconds to connect. The mapping must not wait for a database that is not started.
     */
    private const int TIMEOUT = 2;

    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * @return array{data: array<string, mixed>, untrusted: array<string, string>, hints: list<string>}
     */
    public function of(EntityModel $entity): array
    {
        $connection = null;
        try {
            $connection = $this->open($entity->manager);

            return $this->read($connection, $entity->tables);
        } catch (\Throwable $exception) {
            return [
                'data' => ['read' => false],
                'untrusted' => ['database_error' => Redactor::clean($exception->getMessage())],
                'hints' => ['The database was not read, see database_error: its triggers and the actions of its foreign keys are unknown, not absent.'],
            ];
        } finally {
            $connection?->close();
        }
    }

    /**
     * @param list<TableName> $tables
     *
     * @return array{data: array<string, mixed>, untrusted: array<string, string>, hints: list<string>}
     */
    private function read(Connection $connection, array $tables): array
    {
        $schemaManager = $connection->createSchemaManager();
        $missing = [];
        $actions = [];
        foreach ($tables as $table) {
            \assert('' !== $table->name && '' !== $table->schema);
            $name = $table->quoted ? OptionallyQualifiedName::quoted($table->name, $table->schema) : OptionallyQualifiedName::unquoted($table->name, $table->schema);
            if ([] === $schemaManager->introspectTableColumns($name)) {
                $missing[] = (string) $table;

                continue;
            }
            foreach ($schemaManager->introspectTableForeignKeyConstraints($name) as $key) {
                $actions[] = self::action((string) $table, $key);
            }
        }

        $hints = [];
        if ([] !== $missing) {
            $hints[] = 'Missing from the database: '.implode(', ', $missing).'. What will write there once it exists is unknown: call schema_drift.';
        }

        $reader = new TriggerReader($connection, array_values(array_filter(array_map(static fn (TableName $table): ?string => $table->schema, $tables), \is_string(...))));
        $triggers = $reader->all();
        if (null === $triggers) {
            $hints[] = 'Triggers are read on PostgreSQL, MySQL, MariaDB and SQLite only. Here they are unknown, not absent.';
        } elseif (!$reader->seesEverything()) {
            $hints[] = 'This database account has no TRIGGER privilege on the whole database, which then hides triggers without saying so: there may be others.';
            $triggers = [] === $triggers ? null : $triggers;
        }

        $on = static fn (Trigger $trigger): bool => array_any($tables, $trigger->isOn(...));
        $naming = static fn (Trigger $trigger): bool => !$on($trigger) && array_any($tables, static fn (TableName $table): bool => $trigger->names($table->name));

        return [
            'data' => [
                'read' => true,
                'foreign_key_actions' => array_values(array_filter($actions)),
                'triggers' => null === $triggers ? null : array_values(array_filter($triggers, $on)),
                'triggers_of_other_tables_naming_it' => null === $triggers ? null : array_values(array_filter($triggers, $naming)),
            ] + ([] === $missing ? [] : ['missing_tables' => $missing]),
            'untrusted' => [],
            'hints' => $hints,
        ];
    }

    /**
     * Null when the key only refuses: it writes nothing.
     *
     * @return array<string, mixed>|null
     */
    private static function action(string $table, ForeignKeyConstraint $key): ?array
    {
        $writes = array_map(
            static fn (ReferentialAction $action): string => $action->value,
            array_filter(
                ['on_delete' => $key->getOnDeleteAction(), 'on_update' => $key->getOnUpdateAction()],
                static fn (ReferentialAction $action): bool => \in_array($action, [ReferentialAction::CASCADE, ReferentialAction::SET_NULL, ReferentialAction::SET_DEFAULT], true),
            ),
        );
        if ([] === $writes) {
            return null;
        }

        return [
            'table' => $table,
            'columns' => array_map(static fn (UnqualifiedName $name): string => $name->getIdentifier()->getValue(), $key->getReferencingColumnNames()),
            'references' => str_replace('"', '', $key->getReferencedTableName()->toString()),
        ] + $writes;
    }

    /**
     * A connection of its own: the one of the application may wait for minutes.
     */
    private function open(string $manager): Connection
    {
        $entityManager = $this->registry->getManager($manager);
        \assert($entityManager instanceof EntityManagerInterface);
        $params = $entityManager->getConnection()->getParams();
        // A wrapper belongs to the application. With replicas, the server is described one level below.
        unset($params['wrapperClass']);
        if (isset($params['primary'])) {
            $params = $params['primary'] + $params;
        }

        $driver = $params['driver'] ?? '';
        if (str_ends_with($driver, 'sqlite') || str_ends_with($driver, 'sqlite3')) {
            // SQLite creates the file it does not find.
            if (isset($params['path']) && !is_file($params['path'])) {
                throw new \RuntimeException('The SQLite file does not exist.');
            }
        } elseif (str_starts_with($driver, 'pdo_')) {
            $params['driverOptions'] = [\PDO::ATTR_TIMEOUT => self::TIMEOUT] + ($params['driverOptions'] ?? []);
        }

        return DriverManager::getConnection($params);
    }
}
