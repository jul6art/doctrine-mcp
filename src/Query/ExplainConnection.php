<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Third barrier of explain: a connection of its own, which may use an account without write privileges.
 */
final readonly class ExplainConnection
{
    public function __construct(
        private ManagerRegistry $registry,
        private ?string $name,
    ) {
    }

    /**
     * @param string|null $fallback the connection to copy when none is configured
     */
    public function open(?string $fallback = null): Connection
    {
        $connection = $this->registry->getConnection($this->name ?? $fallback);
        \assert($connection instanceof Connection);
        $params = $connection->getParams();
        // A wrapper belongs to the application: it may log, retry or pick a replica.
        unset($params['wrapperClass']);

        return DriverManager::getConnection($params);
    }

    /**
     * Whether the account could write. Null when the platform is not supported.
     */
    public function canWrite(): ?bool
    {
        $connection = $this->open();
        try {
            $platform = $connection->getDatabasePlatform();
            if ($platform instanceof PostgreSQLPlatform) {
                return (bool) $connection->fetchOne(<<<'SQL'
                    SELECT CASE WHEN rolsuper OR EXISTS (
                        SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                        WHERE c.relkind IN ('r', 'p') AND n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE 'pg_%'
                        AND has_table_privilege(c.oid, 'INSERT, UPDATE, DELETE, TRUNCATE')
                    ) THEN 1 ELSE 0 END FROM pg_roles WHERE rolname = current_user
                    SQL);
            }
            if ($platform instanceof AbstractMySQLPlatform) {
                return array_any($connection->fetchFirstColumn('SHOW GRANTS'), static fn ($grant): bool => \is_string($grant) && 1 === preg_match('/^GRANT .*\b(ALL PRIVILEGES|INSERT|UPDATE|DELETE|DROP|ALTER|CREATE)\b.* ON /i', $grant));
            }

            return null;
        } finally {
            $connection->close();
        }
    }
}
