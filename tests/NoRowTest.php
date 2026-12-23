<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Doctrine\DBAL\Connection;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The promise of this package: a value written in a table never comes out, whatever the tool and even in an error.
 */
final class NoRowTest extends DatabaseCase
{
    private const string TEXT = 'canary-in-a-row';
    private const string QUOTED = "canary-in-a-row 'quoted' \\ and \"more\"";
    private const string NUMBER = '7351864209';

    #[DataProvider('provideDatabases')]
    public function testNoToolReturnsAValue(?string $variable): void
    {
        [$kernel, $connection] = $this->filled($variable);

        // A new tool has to be added here.
        self::assertSame(array_keys(ToolCatalog::all()), array_keys(self::calls()));
        foreach (self::calls() as $tool => $inputs) {
            foreach ($inputs as $input) {
                $answer = $this->answer($kernel, $tool, $input);
                self::assertSilent($answer);
                self::assertSame(ToolCatalog::EXPLAIN !== $tool || null !== $variable, $answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
            }
        }

        // The values were there to be found.
        self::assertSame(self::TEXT, $connection->fetchOne('SELECT email FROM customer WHERE id = 1'));
    }

    /**
     * These servers read a row while they plan, and quote it in the plan or in the error.
     */
    #[DataProvider('provideServers')]
    public function testAPlanAndItsErrorsHideWhatTheServerRead(string $variable): void
    {
        [$kernel, $connection] = $this->filled($variable);
        $connection->executeStatement('CREATE TABLE secrets (id INT PRIMARY KEY, body VARCHAR(80), amount BIGINT)');
        $connection->insert('secrets', ['id' => 1, 'body' => self::QUOTED, 'amount' => self::NUMBER]);

        foreach ([
            'SELECT * FROM secrets s JOIN customer c ON c.email <> s.body AND c.id <> s.amount WHERE s.id = 1',
            'SELECT * FROM customer WHERE email <> (SELECT body FROM secrets WHERE id = 1) AND id <> (SELECT amount FROM secrets WHERE id = 1)',
            'SELECT (SELECT body FROM secrets WHERE id = 1), (SELECT amount FROM secrets WHERE id = 1)',
        ] as $sql) {
            $answer = $this->answer($kernel, 'explain', ['sql' => $sql]);
            self::assertTrue($answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
            self::assertSilent($answer);
        }

        if ('DOCTRINE_MCP_POSTGRES_URL' !== $variable) {
            $error = $this->answer($kernel, 'explain', ['sql' => 'SELECT * FROM customer WHERE email = EXTRACTVALUE(1, CONCAT(0x7e, (SELECT body FROM secrets WHERE id = 1)))']);
            self::assertSame('database_error', $error['error']['code'] ?? null);
            self::assertSilent($error);
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private static function calls(): array
    {
        $dql = 'SELECT c FROM '.Customer::class.' c WHERE c.id = 1';

        return [
            'list_entities' => [[]],
            'describe_entity' => [['entity' => 'Customer'], ['entity' => Invoice::class]],
            'find_column' => [['column' => 'email']],
            'relation_graph' => [['entity' => 'Customer']],
            'dql_to_sql' => [['dql' => $dql]],
            'pending_migrations' => [[]],
            'schema_drift' => [[]],
            'explain' => [['dql' => $dql], ['sql' => 'SELECT email FROM customer WHERE id = 1']],
        ];
    }

    /**
     * @return array{TestKernel, Connection}
     */
    private function filled(?string $variable): array
    {
        $url = $this->url($variable);
        $kernel = $this->boot(new TestKernel(
            ['explain' => ['enabled' => true]],
            [DoctrineMigrationsBundle::class],
            ['doctrine_migrations' => ['migrations_paths' => ['Jul6Art\DoctrineMcp\Tests\Fixtures\Migrations' => __DIR__.'/Fixtures/Migrations']]],
            $url,
        ));
        $connection = self::createSchema($kernel, $url);
        $connection->insert('customer', ['id' => 1, 'email' => self::TEXT, 'active' => 1]);
        $connection->insert('customer', ['id' => 2, 'email' => 'someone-else', 'active' => 1]);
        self::trigger($connection, 'customer_after', 'AFTER UPDATE', 'customer', "UPDATE customer SET email = '".self::TEXT."'");

        return [$kernel, $connection];
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private static function assertSilent(array $answer): void
    {
        $json = json_encode($answer, \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('canary', $json);
        self::assertStringNotContainsString(self::NUMBER, $json);
    }
}
