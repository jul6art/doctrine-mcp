<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Schema;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;

final class SchemaToolsTest extends KernelCase
{
    private string $file;

    #[\Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/doctrine-mcp-'.getmypid().'-'.bin2hex(random_bytes(4)).'.db';
    }

    #[\Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testDrift(): void
    {
        $kernel = $this->boot($this->kernel());
        $manager = self::manager($kernel);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        self::assertSame(['in_sync' => true, 'total' => 0, 'differences' => []], $this->data($kernel, 'schema_drift'));

        $connection = $manager->getConnection();
        $connection->executeStatement('DROP TABLE tag');
        $connection->executeStatement('CREATE TABLE forgotten (id INTEGER)');
        $connection->executeStatement('ALTER TABLE customer ADD COLUMN phone VARCHAR(20) DEFAULT NULL');
        $connection->executeStatement('ALTER TABLE customer DROP COLUMN active');

        $answer = $this->answer($kernel, 'schema_drift');
        self::assertFalse($answer['data']['in_sync']);
        self::assertSame([
            'Table "tag" is mapped but missing from the database.',
            'Table "forgotten" exists in the database but no entity maps it.',
            'Column "customer.active" (boolean) is mapped but missing from the database.',
            'Column "customer.phone" exists in the database but is not mapped.',
        ], $answer['data']['differences']);
        self::assertStringNotContainsStringIgnoringCase('ALTER TABLE', json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    public function testDriftOfIndexesAndKeys(): void
    {
        $kernel = $this->boot($this->kernel());
        $manager = self::manager($kernel);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $connection = $manager->getConnection();
        $connection->executeStatement('DROP INDEX idx_fac_status');
        $connection->executeStatement('CREATE INDEX old_name ON fac (status)');
        $connection->executeStatement('CREATE INDEX forgotten ON customer (email, active)');

        self::assertSame([
            'Index "forgotten" on "customer" (email, active) exists in the database but is not mapped.',
            'Index "old_name" on "fac" should be named "idx_fac_status".',
        ], $this->data($kernel, 'schema_drift')['differences']);
    }

    public function testPendingMigrationsRunsNothing(): void
    {
        $kernel = $this->boot($this->kernel());
        $connection = self::manager($kernel)->getConnection();

        $before = $this->data($kernel, 'pending_migrations');
        self::assertSame(2, $before['pending_total']);
        self::assertSame('Add the invoices', $before['pending'][0]['description']);
        self::assertSame([], self::tables($connection));

        self::assertSame(0, $this->console($kernel, 'doctrine:migrations:migrate', ['version' => 'next', '--no-interaction' => true])->getStatusCode());
        $connection->executeStatement("INSERT INTO doctrine_migration_versions (version) VALUES ('Gone\\\\Version1')");

        $after = $this->data($kernel, 'pending_migrations');
        self::assertSame(1, $after['pending_total']);
        self::assertSame(['Gone\\\\Version1'], $after['executed_but_missing']);
        self::assertNotContains('Table "doctrine_migration_versions" exists in the database but no entity maps it.', $this->data($kernel, 'schema_drift')['differences']);
    }

    public function testAnUnreachableDatabaseSaysSoWithoutItsPassword(): void
    {
        $answer = $this->answer($this->boot(), 'schema_drift');

        self::assertSame('database_unreachable', $answer['error']['code']);
        self::assertStringNotContainsString('s3cret', json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    private function kernel(): TestKernel
    {
        return new TestKernel(
            extraBundles: [DoctrineMigrationsBundle::class],
            extensions: ['doctrine_migrations' => ['migrations_paths' => ['Jul6Art\DoctrineMcp\Tests\Fixtures\Migrations' => __DIR__.'/../Fixtures/Migrations']]],
            url: 'pdo-sqlite:///'.$this->file,
        );
    }

    /**
     * @return list<string>
     */
    private static function tables(Connection $connection): array
    {
        return array_map(static fn (OptionallyQualifiedName $name): string => $name->toString(), $connection->createSchemaManager()->introspectTableNames());
    }

    private static function manager(TestKernel $kernel): EntityManagerInterface
    {
        $registry = $kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $manager = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
