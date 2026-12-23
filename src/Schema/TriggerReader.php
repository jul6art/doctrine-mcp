<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Schema;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;

/**
 * The triggers of a database, read in its catalog. DBAL does not know them.
 */
final readonly class TriggerReader
{
    /**
     * The bits of pg_trigger.tgtype.
     */
    private const array POSTGRES_EVENTS = ['insert' => 4, 'update' => 16, 'delete' => 8, 'truncate' => 32];

    /**
     * @param list<string> $databases on MySQL and MariaDB, those to read besides the current one
     */
    public function __construct(
        private Connection $connection,
        private array $databases = [],
    ) {
    }

    /**
     * @return list<Trigger>|null null when this platform is not supported
     */
    public function all(): ?array
    {
        $platform = $this->connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof PostgreSQLPlatform => $this->postgres(),
            $platform instanceof AbstractMySQLPlatform => $this->mysql(),
            $platform instanceof SQLitePlatform => $this->sqlite(),
            default => null,
        };
    }

    /**
     * MySQL and MariaDB do not say that they hide the triggers from an account without the TRIGGER privilege.
     */
    public function seesEverything(): bool
    {
        if (!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return true;
        }
        $granted = [];
        foreach ($this->connection->fetchFirstColumn('SHOW GRANTS') as $grant) {
            if (\is_string($grant) && 1 === preg_match('/^GRANT (.+?) ON (\S+) TO /', $grant, $parts) && 1 === preg_match('/\b(ALL PRIVILEGES|TRIGGER)\b/', $parts[1])) {
                $granted[] = str_replace(['`', '\\'], '', $parts[2]);
            }
        }

        return \in_array('*.*', $granted, true) || array_all($this->databases(), static fn (string $database): bool => \in_array($database.'.*', $granted, true));
    }

    /**
     * @return list<Trigger>
     */
    private function postgres(): array
    {
        /** @var list<array{name: string, table_name: string, schema_name: string, visible: int|string, type: int|string, state: string, body: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT t.tgname AS name, c.relname AS table_name, t.tgtype AS type, t.tgenabled AS state, p.prosrc AS body,
                n.nspname AS schema_name, CASE WHEN pg_table_is_visible(c.oid) THEN 1 ELSE 0 END AS visible
            FROM pg_trigger t
            JOIN pg_class c ON c.oid = t.tgrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_proc p ON p.oid = t.tgfoid
            WHERE NOT t.tgisinternal
            ORDER BY n.nspname, c.relname, t.tgname
            SQL);

        return array_map(static function (array $row): Trigger {
            $type = (int) $row['type'];

            return new Trigger(
                $row['name'],
                $row['table_name'],
                $row['schema_name'],
                match (true) {
                    0 !== ($type & 2) => 'before',
                    0 !== ($type & 64) => 'instead of',
                    default => 'after',
                },
                array_keys(array_filter(self::POSTGRES_EVENTS, static fn (int $bit): bool => 0 !== ($type & $bit))),
                $row['body'],
                1 === (int) $row['visible'],
                'D' !== $row['state'],
            );
        }, $rows);
    }

    /**
     * @return list<Trigger>
     */
    private function mysql(): array
    {
        /** @var list<array{name: string, table_name: string, schema_name: string, timing: string, event: string, body: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT TRIGGER_NAME AS name, EVENT_OBJECT_TABLE AS table_name, TRIGGER_SCHEMA AS schema_name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event, ACTION_STATEMENT AS body
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA IN (?)
            ORDER BY TRIGGER_SCHEMA, EVENT_OBJECT_TABLE, TRIGGER_NAME
            SQL, [$this->databases()], [ArrayParameterType::STRING]);
        $current = $this->connection->getDatabase();

        return array_map(
            // MariaDB 12 allows several events: "INSERT,UPDATE".
            static fn (array $row): Trigger => new Trigger($row['name'], $row['table_name'], $row['schema_name'], strtolower($row['timing']), explode(',', strtolower($row['event'])), $row['body'], $row['schema_name'] === $current),
            $rows,
        );
    }

    /**
     * @return list<string>
     */
    private function databases(): array
    {
        return array_values(array_unique(array_filter([$this->connection->getDatabase(), ...$this->databases], \is_string(...))));
    }

    /**
     * @return list<Trigger>
     */
    private function sqlite(): array
    {
        /** @var list<array{name: string, table_name: string, body: string}> $rows */
        $rows = $this->connection->fetchAllAssociative("SELECT name, tbl_name AS table_name, sql AS body FROM sqlite_master WHERE type = 'trigger' ORDER BY tbl_name, name");

        return array_map(static function (array $row): Trigger {
            // CREATE TRIGGER name [BEFORE | AFTER | INSTEAD OF] event [OF columns] ON table ... BEGIN
            [$header, $body] = [...preg_split('/\bBEGIN\b/i', $row['body'], 2) ?: [], '', ''];
            $header = str_replace($row['name'], '', $header);
            $timing = 1 === preg_match('/\b(BEFORE|AFTER|INSTEAD\s+OF)\b/i', $header, $found) ? strtolower($found[1]) : 'before';
            $event = 1 === preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $header, $found) ? [strtolower($found[1])] : [];

            return new Trigger($row['name'], $row['table_name'], null, (string) preg_replace('/\s+/', ' ', $timing), $event, $body);
        }, $rows);
    }
}
