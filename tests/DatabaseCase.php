<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;

/**
 * The same test on SQLite, always, and on the servers that the environment names: throwaway databases, emptied each time.
 */
abstract class DatabaseCase extends KernelCase
{
    private ?string $file = null;

    #[\Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        if (null !== $this->file && is_file($this->file)) {
            unlink($this->file);
        }
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideDatabases(): iterable
    {
        yield 'SQLite' => [null];
        yield from self::provideServers();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideServers(): iterable
    {
        yield 'PostgreSQL' => ['DOCTRINE_MCP_POSTGRES_URL'];
        yield 'MySQL' => ['DOCTRINE_MCP_MYSQL_URL'];
        yield 'MariaDB' => ['DOCTRINE_MCP_MARIADB_URL'];
    }

    protected function url(?string $variable): string
    {
        if (null === $variable) {
            $this->file = sys_get_temp_dir().'/doctrine-mcp-'.getmypid().'-'.bin2hex(random_bytes(4)).'.db';

            return 'pdo-sqlite:///'.$this->file;
        }
        $url = getenv($variable);

        return \is_string($url) && '' !== $url ? $url : self::markTestSkipped($variable.' is not set.');
    }

    protected static function emptied(string $url): Connection
    {
        $connection = DriverManager::getConnection(new DsnParser()->parse($url));
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            $connection->executeStatement('DROP SCHEMA public CASCADE');
            $connection->executeStatement('CREATE SCHEMA public');
        } elseif ($platform instanceof AbstractMySQLPlatform) {
            $name = (string) $connection->getDatabase();
            $connection->executeStatement('DROP DATABASE '.$name);
            $connection->executeStatement('CREATE DATABASE '.$name);
            $connection->executeStatement('USE '.$name);
        }

        return $connection;
    }

    /**
     * An empty database, then the tables of the default entity manager.
     */
    protected static function createSchema(TestKernel $kernel, string $url): Connection
    {
        $connection = self::emptied($url);
        $registry = $kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $manager = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        return $connection;
    }

    /**
     * @param string $timing AFTER INSERT, for example
     */
    protected static function trigger(Connection $connection, string $name, string $timing, string $table, string $body): void
    {
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $connection->executeStatement("CREATE FUNCTION {$name}_run() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN {$body}; RETURN NEW; END \$\$");
            $connection->executeStatement("CREATE TRIGGER {$name} {$timing} ON {$table} FOR EACH ROW EXECUTE FUNCTION {$name}_run()");

            return;
        }
        $connection->executeStatement("CREATE TRIGGER {$name} {$timing} ON {$table} FOR EACH ROW BEGIN {$body}; END");
    }
}
