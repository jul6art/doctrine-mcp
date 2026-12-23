<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Jul6Art\DoctrineMcp\Query\PlanCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlanCleanerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTexts(): iterable
    {
        yield 'MySQL does not escape' => ["(`app`.`q`.`x` = 'it's here')", "(`app`.`q`.`x` = '?')"];
        yield 'several values' => ["q.x = 'a' and q.y = 'b' and q.m = 42", "q.x = '?' and q.m = ?"];
        yield 'numbers' => ['t1.m = -42.5 and t2.idx_3 > 1.5e10 or `4u`.b = 0x616263', 't1.m = -? and t2.idx_3 > ? or `4u`.b = ?'];
        yield 'on two lines' => ["x = 'a\nb'", "x = '?'"];
        yield 'nothing to hide' => ['Using index for group-by', 'Using index for group-by'];
    }

    #[DataProvider('provideTexts')]
    public function testText(string $text, string $expected): void
    {
        self::assertSame($expected, PlanCleaner::clean($text));
    }

    public function testThePlanKeepsWhatItIsReadFor(): void
    {
        $plan = ['query_block' => ['select_id' => 1, 'cost_info' => ['query_cost' => '0.35'], 'table' => ['table_name' => 'fac', 'key' => '2024_status', 'key_length' => '42', 'rows' => 3, 'used_columns' => ['id'], 'attached_condition' => "fac.status = 'paid'"]]];
        $expected = $plan;
        $expected['query_block']['table']['attached_condition'] = "fac.status = '?'";

        self::assertSame($expected, PlanCleaner::clean($plan));
    }
}
