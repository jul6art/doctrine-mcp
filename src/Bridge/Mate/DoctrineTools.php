<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\Mate;

use Jul6Art\DoctrineMcp\Runner\ConsoleRunner;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;

/**
 * The same tools for Symfony AI Mate, which finds this class by itself. Never a service of the application.
 */
final readonly class DoctrineTools
{
    public function __construct(private ConsoleRunner $runner)
    {
    }

    /**
     * @param string|null $query Only the entities whose class or table contains this text
     * @param int         $limit At most this many entities, up to 200
     */
    #[MateTool(name: 'doctrine-list-entities', title: 'List the entities', description: 'Lists the Doctrine entities of this project: class, table, number of fields and relations. Call it to find the name of an entity, or before creating one that may already exist.')]
    public function listEntities(?string $query = null, int $limit = 50): string
    {
        return $this->call(ToolCatalog::LIST_ENTITIES, ['query' => $query, 'limit' => $limit]);
    }

    /**
     * @param string $entity Short name (Invoice) or full class name
     */
    #[MateTool(name: 'doctrine-describe-entity', title: 'Describe an entity', description: 'Returns the mapping of one entity as Doctrine sees it now: properties with their physical columns, types, relations, indexes, inheritance, declared callbacks and listeners, and what the connected database writes by itself: foreign key actions and triggers. Call it before writing a query, a migration, a form or a change to that entity, instead of guessing a column name.')]
    public function describeEntity(string $entity): string
    {
        return $this->call(ToolCatalog::DESCRIBE_ENTITY, ['entity' => $entity]);
    }

    /**
     * @param string      $column Physical name of the column
     * @param string|null $table  Physical name of the table, to narrow the search
     */
    #[MateTool(name: 'doctrine-find-column', title: 'Find the property of a column', description: 'Returns the entity property behind a physical column, join columns included. Call it when a column seen in SQL, in a log or in the database has a name that does not appear in the code.')]
    public function findColumn(string $column, ?string $table = null): string
    {
        return $this->call(ToolCatalog::FIND_COLUMN, ['column' => $column, 'table' => $table]);
    }

    /**
     * @param string $entity Short name (Invoice) or full class name
     * @param int    $depth  How many relations to follow, up to 3
     */
    #[MateTool(name: 'doctrine-relation-graph', title: 'Relations around an entity', description: 'Returns the entities linked to one, with a Mermaid diagram. Call it to understand a part of the model before changing a relation or writing a join.')]
    public function relationGraph(string $entity, int $depth = 1): string
    {
        return $this->call(ToolCatalog::RELATION_GRAPH, ['entity' => $entity, 'depth' => $depth]);
    }

    /**
     * @param string      $dql     A DQL query
     * @param string|null $manager Entity manager, when the project has several
     */
    #[MateTool(name: 'doctrine-dql-to-sql', title: 'Translate DQL to SQL', description: 'Returns the SQL that a DQL query becomes, its parameters and the SQL filters applied to it, or left out of it. Nothing is executed. Call it to check that a query is valid.')]
    public function dqlToSql(string $dql, ?string $manager = null): string
    {
        return $this->call(ToolCatalog::DQL_TO_SQL, ['dql' => $dql, 'manager' => $manager]);
    }

    #[MateTool(name: 'doctrine-pending-migrations', title: 'Pending migrations', description: 'Lists the Doctrine migrations that this database has not executed yet. Call it before generating a migration, or when a column is missing. It runs nothing.')]
    public function pendingMigrations(): string
    {
        return $this->call(ToolCatalog::PENDING_MIGRATIONS, []);
    }

    /**
     * @param string|null $manager Entity manager, when the project has several
     */
    #[MateTool(name: 'doctrine-schema-drift', title: 'Mapping and database differences', description: 'Compares the mapping with the schema of the connected database and lists the differences in plain words. Call it when a query fails on a missing column or table.')]
    public function schemaDrift(?string $manager = null): string
    {
        return $this->call(ToolCatalog::SCHEMA_DRIFT, ['manager' => $manager]);
    }

    /**
     * @param string|null          $dql        A DQL query
     * @param string|null          $sql        A single SELECT, instead of dql
     * @param array<string, mixed> $parameters Values of the parameters, by name
     * @param string|null          $manager    Entity manager, when the project has several
     */
    #[MateTool(name: 'doctrine-explain', title: 'Explain a query', description: 'Returns the plan the database would use for one SELECT, given in DQL or in SQL. The query is not executed. Off by default in the configuration of the project.')]
    public function explain(?string $dql = null, ?string $sql = null, array $parameters = [], ?string $manager = null): string
    {
        return $this->call(ToolCatalog::EXPLAIN, ['dql' => $dql, 'sql' => $sql, 'parameters' => $parameters, 'manager' => $manager]);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function call(string $tool, array $input): string
    {
        return ResponseEncoder::encode(json_decode($this->runner->call($tool, $input)->toJson(), true, flags: \JSON_THROW_ON_ERROR));
    }
}
