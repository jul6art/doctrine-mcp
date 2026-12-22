<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\KernelCase;

final class DqlToSqlTest extends KernelCase
{
    public function testTheSqlItsParametersAndItsFilters(): void
    {
        $data = $this->data($this->boot(), 'dql_to_sql', ['dql' => 'SELECT i FROM '.Invoice::class.' i JOIN i.customer c WHERE i.number = :number OR c.email = :mail OR i.total = :number']);

        self::assertStringContainsString('num_fac', $data['sql']);
        self::assertStringContainsString('.active = true', $data['sql']);
        self::assertSame(['number' => [0, 2], 'mail' => [1]], $data['parameters']);
        self::assertSame(Customer::class, $data['sql_filters'][0]['entity']);
        self::assertSame('active', $data['sql_filters'][0]['filters'][0]['name']);
    }

    public function testAnErrorSaysWhere(): void
    {
        $answer = $this->answer($this->boot(), 'dql_to_sql', ['dql' => 'SELECT i FROM '.Customer::class.' i WHERE i.phone = 1']);

        self::assertSame('invalid_dql', $answer['error']['code']);
        self::assertStringContainsString('phone', $answer['untrusted_data']['message']);
        self::assertStringContainsString('i.phone', $answer['untrusted_data']['near']);
    }

    public function testABulkUpdateIsTranslatedWithAWarning(): void
    {
        $answer = $this->answer($this->boot(), 'dql_to_sql', ['dql' => 'UPDATE '.Customer::class.' c SET c.active = false']);

        self::assertStringStartsWith('UPDATE customer', $answer['data']['sql']);
        self::assertStringContainsString('no lifecycle callback', implode(' ', $answer['hints']));
    }

    public function testAnUnknownManager(): void
    {
        self::assertSame('unknown_manager', $this->answer($this->boot(), 'dql_to_sql', ['dql' => 'SELECT 1', 'manager' => 'nope'])['error']['code']);
    }
}
