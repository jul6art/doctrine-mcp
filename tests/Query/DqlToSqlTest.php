<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Tag;
use Jul6Art\DoctrineMcp\Tests\Fixtures\ShyTenantFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TenantFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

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

    /**
     * The SQL without the filter would look right, and return the rows of every tenant.
     */
    public function testAFilterWithoutItsValueGivesNoSql(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => true]);
        $answer = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT i FROM '.Invoice::class.' i JOIN i.customer c']);

        self::assertSame('unresolved_filter', $answer['error']['code']);
        self::assertStringContainsString('"tenant" on '.Customer::class, $answer['error']['message']);
        self::assertStringNotContainsString('SELECT', json_encode($answer, \JSON_THROW_ON_ERROR));

        // An entity it does not concern is not refused, and the filter is still named.
        $data = $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT t FROM '.Tag::class.' t']);
        self::assertContains(['name' => 'tenant', 'class' => TenantFilter::class, 'enabled' => true], $data['filters_not_applied']);

        $filters = array_column($this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['sql_filters'], null, 'name');
        self::assertFalse($filters['tenant']['resolved']);
        self::assertArrayNotHasKey('resolved', $filters['active']);
    }

    public function testAFilterWithItsValueIsApplied(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => true, 'parameters' => ['tenant' => '7']]);
        $data = $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c']);

        self::assertStringContainsString("tenant_id = '7'", $data['sql']);
        self::assertArrayNotHasKey('filters_not_applied', $data);
    }

    /**
     * The usual case: a listener enables the filter during a request, and the console never does.
     */
    public function testAFilterThatIsNotEnabledIsNotPassedOver(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => false]);
        $answer = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c']);

        self::assertStringNotContainsString('tenant_id', $answer['data']['sql']);
        self::assertSame([[
            'name' => 'tenant',
            'class' => TenantFilter::class,
            'enabled' => false,
            'would_add' => [['alias' => 'c', 'condition' => 'unknown: the filter needs a parameter that is not set here', 'resolved' => false]],
        ]], $answer['data']['filters_not_applied']);
        self::assertStringContainsString('so not in this SQL: tenant', implode(' ', $answer['hints']));

        // Asking the filter did not enable it.
        self::assertStringNotContainsString('tenant_id', $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['sql']);
        self::assertSame('tenant', $this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['filters_not_applied'][0]['name']);
    }

    public function testAFilterThatStaysSilentWithoutItsValueIsNamed(): void
    {
        foreach ([true, false] as $enabled) {
            $answer = $this->answer($this->kernel(['class' => ShyTenantFilter::class, 'enabled' => $enabled]), 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c']);

            self::assertSame([['name' => 'tenant', 'class' => ShyTenantFilter::class, 'enabled' => $enabled]], $answer['data']['filters_not_applied']);
            self::assertStringContainsString('These filters add nothing here: tenant', implode(' ', $answer['hints']));
        }
    }

    public function testADatabaseThatDoesNotAnswerIsNotAMissingValue(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => true, 'parameters' => ['tenant' => '7']], TestKernel::UNREACHABLE);

        self::assertSame('database_unreachable', $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['error']['code']);

        $filters = array_column($this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['sql_filters'], 'condition', 'name');
        self::assertStringContainsString('needs the database', $filters['tenant']);
    }

    /**
     * @param array<string, mixed> $tenant
     */
    private function kernel(array $tenant, string $url = 'pdo-sqlite:///:memory:'): TestKernel
    {
        return $this->boot(new TestKernel(url: $url, build: static function (ContainerBuilder $container) use ($tenant): void {
            $container->loadFromExtension('doctrine', ['orm' => ['entity_managers' => ['default' => ['filters' => ['tenant' => $tenant]]]]]);
        }));
    }
}
