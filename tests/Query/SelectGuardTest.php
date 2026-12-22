<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Jul6Art\DoctrineMcp\Query\SelectGuard;
use Jul6Art\DoctrineMcp\Tool\ToolException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class SelectGuardTest extends TestCase
{
    #[DataProvider('provideReads')]
    #[DoesNotPerformAssertions]
    public function testARead(string $sql): void
    {
        SelectGuard::check($sql);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideReads(): iterable
    {
        yield 'plain' => ['SELECT * FROM fac WHERE num_fac = ?'];
        yield 'final semicolon' => ['select 1; '];
        yield 'common table' => ['WITH x AS (SELECT 1) SELECT * FROM x'];
        yield 'union' => ['(SELECT 1) UNION (SELECT 2)'];
        yield 'words in a text' => ["SELECT 'delete from; update -- /* it''s' AS \"drop\" FROM `insert`"];
        yield 'a function named like an order' => ["SELECT REPLACE(name, 'a', 'b') FROM t"];
        yield 'a column named like an order' => ['SELECT t.load, t.begin FROM t'];
        yield 'part of a word' => ['SELECT updated_at, deleted FROM settings'];
    }

    #[DataProvider('provideRefusals')]
    public function testARefusal(string $sql): void
    {
        $this->expectException(ToolException::class);

        SelectGuard::check($sql);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusals(): iterable
    {
        yield 'insert' => ['INSERT INTO t VALUES (1)'];
        yield 'update' => ['UPDATE t SET a = 1'];
        yield 'delete' => [' delete from t'];
        yield 'drop' => ['DROP TABLE t'];
        yield 'write in a common table' => ['WITH x AS (DELETE FROM t RETURNING *) SELECT * FROM x'];
        yield 'write after a common table' => ['WITH x AS (SELECT 1) DELETE FROM t'];
        yield 'two statements' => ['SELECT 1; DELETE FROM t'];
        yield 'select into' => ['SELECT * INTO copy FROM t'];
        yield 'analyze' => ['ANALYZE SELECT 1'];
        yield 'lock' => ['SELECT * FROM t FOR UPDATE'];
        yield 'shared lock' => ['SELECT * FROM t FOR KEY SHARE'];
        yield 'mysql file' => ["SELECT 1 INTO OUTFILE '/tmp/x'"];
        yield 'executable comment' => ['SELECT 1 /*! ; DELETE FROM t */'];
        // What one database reads as text, another one reads as an order.
        yield 'backslash that ends a text on PostgreSQL' => ["SELECT '\\'; DELETE FROM t; --'"];
        yield 'comment that hides a quote' => ["SELECT 1 -- '\n; DELETE FROM t --'"];
        yield 'comment of MySQL, operator of PostgreSQL' => ["SELECT 1 # '\n; DELETE FROM t #'"];
        yield 'dollar quotes' => ['SELECT $$ $$; DELETE FROM t'];
        yield 'empty' => [''];
    }
}
