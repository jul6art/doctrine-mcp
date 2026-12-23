<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Schema;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Jul6Art\DoctrineMcp\Tests\DatabaseCase;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the database writes by itself, that no PHP code shows.
 */
final class DatabaseWritersTest extends DatabaseCase
{
    #[DataProvider('provideDatabases')]
    public function testTriggersAndForeignKeyActions(?string $variable): void
    {
        $url = $this->url($variable);
        $kernel = $this->boot(new TestKernel(url: $url));
        $connection = self::createSchema($kernel, $url);

        $line = $this->answer($kernel, 'describe_entity', ['entity' => 'InvoiceLine']);
        self::assertSame([
            'read' => true,
            'foreign_key_actions' => [['table' => 'invoice_line', 'columns' => ['fac_id'], 'references' => 'fac', 'on_delete' => 'CASCADE']],
            'triggers' => [],
            'triggers_of_other_tables_naming_it' => [],
        ], $line['data']['database']);
        self::assertArrayNotHasKey('untrusted_data', $line);

        self::trigger($connection, 'line_after', 'AFTER INSERT', 'invoice_line', 'UPDATE fac SET total = total + 1');
        self::trigger($connection, 'tag_before', 'BEFORE DELETE', 'tag', "UPDATE customer SET email = 's3cret'");

        $database = $this->data($kernel, 'describe_entity', ['entity' => 'InvoiceLine'])['database'];
        self::assertSame([['name' => 'line_after', 'table' => 'invoice_line', 'timing' => 'after', 'events' => ['insert']]], $database['triggers']);

        $answer = $this->answer($kernel, 'describe_entity', ['entity' => Invoice::class]);
        self::assertSame([], $answer['data']['database']['triggers']);
        self::assertSame(['line_after'], array_column($answer['data']['database']['triggers_of_other_tables_naming_it'], 'name'));
        // The join table of a relation belongs to the entity that owns it.
        self::assertSame(['fac_tag', 'fac_tag'], array_column($answer['data']['database']['foreign_key_actions'], 'table'));

        $customer = $this->answer($kernel, 'describe_entity', ['entity' => 'Customer']);
        self::assertSame([['name' => 'tag_before', 'table' => 'tag', 'timing' => 'before', 'events' => ['delete']]], $customer['data']['database']['triggers_of_other_tables_naming_it']);
        // The body of a trigger may hold anything.
        self::assertStringNotContainsString('s3cret', json_encode($customer, \JSON_THROW_ON_ERROR));
    }

    #[DataProvider('provideDatabases')]
    public function testATableThatDoesNotExistIsNotATableNobodyWrites(?string $variable): void
    {
        $url = $this->url($variable);
        $kernel = $this->boot(new TestKernel(url: $url));
        self::createSchema($kernel, $url)->executeStatement('DROP TABLE invoice_line');

        $answer = $this->answer($kernel, 'describe_entity', ['entity' => 'InvoiceLine']);
        self::assertSame(['invoice_line'], $answer['data']['database']['missing_tables']);
        self::assertStringContainsString('Missing from the database: invoice_line', $answer['hints'][1]);
    }

    public function testPostgresDisabledTriggersAndOtherSchemas(): void
    {
        $url = $this->url('DOCTRINE_MCP_POSTGRES_URL');
        $kernel = $this->boot(new TestKernel(url: $url));
        $connection = self::createSchema($kernel, $url);
        $connection->executeStatement('DROP SCHEMA IF EXISTS other CASCADE');
        $connection->executeStatement('CREATE SCHEMA other');
        $connection->executeStatement('CREATE TABLE other.customer (id INT)');
        self::trigger($connection, 'elsewhere', 'AFTER INSERT', 'other.customer', 'PERFORM 1');
        self::trigger($connection, 'asleep', 'BEFORE INSERT OR UPDATE', 'customer', 'PERFORM 1');
        $connection->executeStatement('ALTER TABLE customer DISABLE TRIGGER asleep');

        // The one of the other schema has the same table name, and is not ours.
        self::assertSame(
            [['name' => 'asleep', 'table' => 'customer', 'timing' => 'before', 'events' => ['insert', 'update'], 'enabled' => false]],
            $this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['database']['triggers'],
        );
        $connection->executeStatement('DROP SCHEMA other CASCADE');
    }

    /**
     * The catalog of MySQL is simply empty for such an account.
     */
    #[DataProvider('provideMySQL')]
    public function testHiddenTriggersAreNotAbsentTriggers(string $variable): void
    {
        $url = $this->url($variable);
        $connection = self::createSchema($this->boot(new TestKernel(url: $url)), $url);
        self::assertInstanceOf(AbstractMySQLPlatform::class, $connection->getDatabasePlatform());
        self::trigger($connection, 'hidden', 'AFTER INSERT', 'customer', 'UPDATE tag SET id = id');
        $connection->executeStatement("CREATE USER IF NOT EXISTS dmcp_blind@'%' IDENTIFIED BY 'reader'");
        $connection->executeStatement(\sprintf("GRANT SELECT ON %s.* TO dmcp_blind@'%%'", (string) $connection->getDatabase()));

        $answer = $this->answer($this->boot(new TestKernel(url: (string) preg_replace('~//[^@]+@~', '//dmcp_blind:reader@', $url))), 'describe_entity', ['entity' => 'Customer']);
        self::assertTrue($answer['data']['database']['read']);
        self::assertNull($answer['data']['database']['triggers']);
        self::assertStringContainsString('no TRIGGER privilege', $answer['hints'][1]);

        $connection->executeStatement(\sprintf("GRANT TRIGGER ON %s.* TO dmcp_blind@'%%'", (string) $connection->getDatabase()));
        $answer = $this->answer($this->boot(new TestKernel(url: (string) preg_replace('~//[^@]+@~', '//dmcp_blind:reader@', $url))), 'describe_entity', ['entity' => 'Customer']);
        self::assertSame(['hidden'], array_column($answer['data']['database']['triggers'], 'name'));
        self::assertCount(1, $answer['hints']);
        $connection->executeStatement("DROP USER dmcp_blind@'%'");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMySQL(): iterable
    {
        yield 'MySQL' => ['DOCTRINE_MCP_MYSQL_URL'];
        yield 'MariaDB' => ['DOCTRINE_MCP_MARIADB_URL'];
    }

    public function testAMissingSqliteFileIsNotCreated(): void
    {
        $url = $this->url(null);
        $answer = $this->answer($this->boot(new TestKernel(url: $url)), 'describe_entity', ['entity' => 'Tag']);

        self::assertSame(['read' => false], $answer['data']['database']);
        self::assertFileDoesNotExist(substr($url, \strlen('pdo-sqlite:///')));
    }
}
