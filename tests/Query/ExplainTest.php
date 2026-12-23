<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Query\ReadOnlySession;
use Jul6Art\DoctrineMcp\Tests\DatabaseCase;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TenantFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * On real servers, with an account that may do anything: each barrier has to hold without the two others.
 *
 * DOCTRINE_MCP_POSTGRES_URL, DOCTRINE_MCP_MYSQL_URL and DOCTRINE_MCP_MARIADB_URL name throwaway databases.
 */
final class ExplainTest extends DatabaseCase
{
    private const string WRITER = 'INSERT INTO victim VALUES (2)';

    #[DataProvider('provideServers')]
    public function testThePlanOfADqlAndOfASqlQuery(string $variable): void
    {
        $url = $this->url($variable);
        self::reset($url);
        $kernel = $this->boot(new TestKernel(['explain' => ['enabled' => true]], url: $url));
        $registry = $kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $manager = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema([$manager->getClassMetadata(Customer::class)]);

        $answer = $this->answer($kernel, 'explain', ['dql' => 'SELECT c FROM '.Customer::class.' c WHERE c.email = :mail AND c.id > :id', 'parameters' => ['id' => 3, 'mail' => 'a@b.c']]);
        self::assertTrue($answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertIsArray($answer['untrusted_data']['plan']);
        self::assertStringContainsStringIgnoringCase('customer', json_encode($answer['untrusted_data']['plan'], \JSON_THROW_ON_ERROR).$answer['data']['sql']);

        self::assertTrue($this->answer($kernel, 'explain', ['sql' => 'SELECT * FROM customer WHERE id = ?;', 'parameters' => ['1' => 4]])['ok']);
        self::assertTrue($this->answer($kernel, 'explain', ['sql' => 'SELECT * FROM customer WHERE id = :id', 'parameters' => ['id' => 4]])['ok']);

        self::assertStringContainsString('mail', $this->answer($kernel, 'explain', ['dql' => 'SELECT c FROM '.Customer::class.' c WHERE c.email = :mail'])['error']['message']);
        self::assertSame('not_a_select', $this->answer($kernel, 'explain', ['dql' => 'DELETE FROM '.Customer::class.' c'])['error']['code']);
        self::assertSame('not_a_select', $this->answer($kernel, 'explain', ['sql' => 'DELETE FROM customer'])['error']['code']);
        self::assertSame('invalid_input', $this->answer($kernel, 'explain', [])['error']['code']);
        self::assertSame('database_error', $this->answer($kernel, 'explain', ['sql' => 'SELECT * FROM nowhere'])['error']['code']);

        self::assertStringContainsString('an account that can write', (string) preg_replace('/\s+/', ' ', $this->console($kernel, 'doctrine-mcp:about')->getDisplay()));
    }

    #[DataProvider('provideServers')]
    public function testThePlanSaysWhichFilterItLacks(string $variable): void
    {
        $url = $this->url($variable);
        self::reset($url);
        $kernel = $this->boot(new TestKernel(['explain' => ['enabled' => true]], url: $url, build: static function (ContainerBuilder $container): void {
            $container->loadFromExtension('doctrine', ['orm' => ['entity_managers' => ['default' => ['filters' => ['tenant' => ['class' => TenantFilter::class, 'enabled' => false]]]]]]);
        }));
        $registry = $kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $manager = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema([$manager->getClassMetadata(Customer::class)]);

        $answer = $this->answer($kernel, 'explain', ['dql' => 'SELECT c FROM '.Customer::class.' c']);
        self::assertTrue($answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('so not in this SQL: tenant', implode(' ', $answer['hints']));
    }

    /**
     * Without the guard and with an account that owns everything: the session alone.
     */
    #[DataProvider('provideServers')]
    public function testTheSessionAloneStopsAWrite(string $variable): void
    {
        $url = $this->url($variable);
        $admin = self::reset($url);
        $postgres = $admin->getDatabasePlatform() instanceof PostgreSQLPlatform;

        $writes = [
            self::WRITER,
            'UPDATE victim SET id = 3',
            'DELETE FROM victim',
            'DROP TABLE victim',
            'SELECT write_one()',
            ...($postgres ? ['WITH gone AS (DELETE FROM victim RETURNING *) SELECT * FROM gone', 'EXPLAIN ANALYZE DELETE FROM victim', 'SET TRANSACTION READ WRITE', 'COMMIT; DELETE FROM victim'] : ['EXPLAIN SELECT * FROM (SELECT write_one()) t', 'COMMIT; DELETE FROM victim']),
        ];
        foreach ($writes as $write) {
            $stopped = false;
            try {
                new ReadOnlySession(self::connect($url), 5)->run(static function (Connection $session) use ($write): void {
                    foreach (explode('; ', $write) as $order) {
                        $session->fetchOne($order);
                    }
                    $session->executeStatement('DELETE FROM victim');
                });
            } catch (Exception) {
                $stopped = true;
            }
            self::assertTrue($stopped, $write);
            self::assertSame([1], array_map(intval(...), $admin->fetchFirstColumn('SELECT id FROM victim')), $write);
        }
    }

    /**
     * Without the guard and without the session: the account alone.
     */
    #[DataProvider('provideServers')]
    public function testAnAccountThatCannotWriteIsRecognised(string $variable): void
    {
        $url = $this->url($variable);
        $admin = self::reset($url);
        if ($admin->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $admin->executeStatement('DROP ROLE IF EXISTS dmcp_reader');
            $admin->executeStatement("CREATE ROLE dmcp_reader LOGIN PASSWORD 'reader'");
            $admin->executeStatement('GRANT SELECT ON ALL TABLES IN SCHEMA public TO dmcp_reader');
        } else {
            $admin->executeStatement("CREATE USER IF NOT EXISTS dmcp_reader@'%' IDENTIFIED BY 'reader'");
            $admin->executeStatement(\sprintf("GRANT SELECT ON %s.* TO dmcp_reader@'%%'", (string) $admin->getDatabase()));
        }
        $reader = (string) preg_replace('~//[^@]+@~', '//dmcp_reader:reader@', $url);

        $tester = $this->console($this->boot(new TestKernel(['explain' => ['enabled' => true]], url: $reader)), 'doctrine-mcp:about');
        self::assertStringContainsString('an account that cannot write', $tester->getDisplay());

        $this->expectException(Exception::class);
        self::connect($reader)->executeStatement('DELETE FROM victim');
    }

    #[DataProvider('provideServers')]
    public function testTheTimeout(string $variable): void
    {
        $url = $this->url($variable);
        $postgres = self::reset($url)->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $started = microtime(true);

        try {
            new ReadOnlySession(self::connect($url), 1)->run(static fn (Connection $session): mixed => $session->fetchOne($postgres ? 'SELECT pg_sleep(15)' : 'SELECT COUNT(*) FROM information_schema.columns a, information_schema.columns b, information_schema.columns c'));
            self::fail('The statement ended.');
        } catch (Exception) {
            self::assertLessThan(8, microtime(true) - $started);
        }
    }

    public function testItIsOffByDefaultAndKnowsItsPlatforms(): void
    {
        $off = $this->answer($this->boot(), 'explain', ['sql' => 'SELECT 1'])['error'];
        self::assertSame('tool_unavailable', $off['code']);
        self::assertStringContainsString('off by default', $off['hint']);

        $sqlite = $this->boot(new TestKernel(['explain' => ['enabled' => true]], url: 'pdo-sqlite:///:memory:'));
        self::assertSame('unsupported_platform', $this->answer($sqlite, 'explain', ['sql' => 'SELECT 1'])['error']['code']);
    }

    private static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser()->parse($url));
    }

    private static function reset(string $url): Connection
    {
        $connection = self::emptied($url);
        $postgres = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $connection->executeStatement('CREATE TABLE victim (id INT)'.($postgres ? '' : ' ENGINE=InnoDB'));
        $connection->executeStatement('INSERT INTO victim VALUES (1)');
        $connection->executeStatement($postgres
            ? 'CREATE FUNCTION write_one() RETURNS int LANGUAGE plpgsql AS $$ BEGIN '.self::WRITER.'; RETURN 1; END $$'
            : 'CREATE FUNCTION write_one() RETURNS int DETERMINISTIC MODIFIES SQL DATA BEGIN '.self::WRITER.'; RETURN 1; END');

        return $connection;
    }
}
