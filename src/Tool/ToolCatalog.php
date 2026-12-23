<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

/**
 * What each tool is called, does and takes. The server reads it without starting the application: no service here.
 */
final class ToolCatalog
{
    public const string LIST_ENTITIES = 'list_entities';
    public const string DESCRIBE_ENTITY = 'describe_entity';
    public const string FIND_COLUMN = 'find_column';
    public const string RELATION_GRAPH = 'relation_graph';
    public const string DQL_TO_SQL = 'dql_to_sql';
    public const string PENDING_MIGRATIONS = 'pending_migrations';
    public const string SCHEMA_DRIFT = 'schema_drift';
    public const string EXPLAIN = 'explain';

    /**
     * Always there. The others depend on a package or on the configuration.
     */
    public const array BASE = [self::LIST_ENTITIES, self::DESCRIBE_ENTITY, self::FIND_COLUMN, self::RELATION_GRAPH, self::DQL_TO_SQL, self::SCHEMA_DRIFT];

    private const array MANAGER = ['type' => 'string', 'description' => 'Entity manager, when the project has several. Default: the default one'];

    public static function get(string $name): ToolDefinition
    {
        return self::all()[$name] ?? throw new ToolException('unknown_tool', \sprintf('There is no tool named "%s".', $name), 'Tools: '.implode(', ', array_keys(self::all())).'.');
    }

    /**
     * @return array<string, ToolDefinition>
     */
    public static function all(): array
    {
        $entity = ['type' => 'string', 'description' => 'Short name (Invoice) or full class name (App\\Entity\\Invoice)'];
        $dql = ['type' => 'string', 'description' => 'A DQL query'];

        $definitions = [
            new ToolDefinition(
                self::LIST_ENTITIES,
                'List the entities',
                'Lists the Doctrine entities of this project: class, table, number of fields and relations. Call it to find the name of an entity, or before creating one that may already exist.',
                [
                    'query' => ['type' => 'string', 'description' => 'Only the entities whose class or table contains this text'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'At most this many entities. Default: 50'],
                ],
            ),
            new ToolDefinition(
                self::DESCRIBE_ENTITY,
                'Describe an entity',
                'Returns the mapping of one entity as Doctrine sees it now: properties with their physical columns, types, relations, indexes, inheritance, the callbacks and listeners that are declared on it, and what the connected database writes by itself: foreign key actions and triggers. Call it before writing a query, a migration, a form or a change to that entity, instead of guessing a column name.',
                ['entity' => $entity],
                ['entity'],
            ),
            new ToolDefinition(
                self::FIND_COLUMN,
                'Find the property of a column',
                'Returns the entity property behind a physical column, join columns included. Call it when a column seen in SQL, in a log or in the database has a name that does not appear in the code.',
                [
                    'column' => ['type' => 'string', 'description' => 'Physical name of the column'],
                    'table' => ['type' => 'string', 'description' => 'Physical name of the table, to narrow the search'],
                ],
                ['column'],
            ),
            new ToolDefinition(
                self::RELATION_GRAPH,
                'Relations around an entity',
                'Returns the entities linked to one, with a Mermaid diagram. Call it to understand a part of the model before changing a relation or writing a join.',
                [
                    'entity' => $entity,
                    'depth' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3, 'description' => 'How many relations to follow. Default: 1'],
                ],
                ['entity'],
            ),
            new ToolDefinition(
                self::DQL_TO_SQL,
                'Translate DQL to SQL',
                'Returns the SQL that a DQL query becomes, its parameters and the SQL filters applied to it, or left out of it. Nothing is executed. Call it to check that a query is valid, or to understand the SQL Doctrine produces.',
                ['dql' => $dql, 'manager' => self::MANAGER],
                ['dql'],
            ),
            new ToolDefinition(
                self::PENDING_MIGRATIONS,
                'Pending migrations',
                'Lists the Doctrine migrations that this database has not executed yet, and those it executed that no longer exist in the code. Call it before generating a migration, or when a column is missing. It runs nothing.',
            ),
            new ToolDefinition(
                self::SCHEMA_DRIFT,
                'Mapping and database differences',
                'Compares the mapping with the schema of the connected database and lists the differences in plain words. Call it when a query fails on a missing column or table, or before generating a migration, to know whether it would contain something else than your change.',
                ['manager' => self::MANAGER],
            ),
            new ToolDefinition(
                self::EXPLAIN,
                'Explain a query',
                'Returns the plan the database would use for one SELECT, given in DQL or in SQL. The query is not executed. Call it to see whether an index is used.',
                [
                    'dql' => $dql,
                    'sql' => ['type' => 'string', 'description' => 'A single SELECT, instead of dql'],
                    'parameters' => ['type' => 'object', 'description' => 'Values of the parameters: {"status": "paid"} for :status, {"1": "paid"} for ?1 or the first ? of a SQL query'],
                    'manager' => self::MANAGER,
                ],
            ),
        ];

        return array_combine(array_map(static fn (ToolDefinition $definition): string => $definition->name, $definitions), $definitions);
    }
}
