<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Jul6Art\DoctrineMcp\Tool\ToolException;

/**
 * Second barrier of explain: a transaction the database itself keeps read-only, and that is never committed.
 */
final readonly class ReadOnlySession
{
    public function __construct(
        private Connection $connection,
        private int $timeout,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(Connection): T $read
     *
     * @return T
     */
    public function run(\Closure $read): mixed
    {
        $platform = $this->connection->getDatabasePlatform();
        $orders = match (true) {
            $platform instanceof PostgreSQLPlatform => [
                \sprintf('SET statement_timeout = %d', $this->timeout * 1000),
                // For the whole session: a COMMIT smuggled into the statement would not lift it.
                'SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY',
            ],
            $platform instanceof MariaDBPlatform => [
                \sprintf('SET SESSION max_statement_time = %d', $this->timeout),
                'SET SESSION TRANSACTION READ ONLY',
            ],
            $platform instanceof AbstractMySQLPlatform => [
                \sprintf('SET SESSION max_execution_time = %d', $this->timeout * 1000),
                'SET SESSION TRANSACTION READ ONLY',
            ],
            default => throw new ToolException('unsupported_platform', 'explain works on PostgreSQL, MySQL and MariaDB only.', 'Read the SQL with dql_to_sql instead.'),
        };
        foreach ($orders as $order) {
            $this->connection->executeStatement($order);
        }

        $this->connection->beginTransaction();
        try {
            // PostgreSQL lets a transaction become read-write until its first query. This is that query.
            $this->connection->fetchOne('SELECT 1');

            return $read($this->connection);
        } finally {
            // Closing the connection cancels the transaction, even when the server has already aborted it.
            $this->connection->close();
        }
    }
}
