<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Tests\Fixtures\ActiveFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Tag;
use Jul6Art\DoctrineMcp\Tests\Fixtures\ShyTenantFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TenantFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TenantsFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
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
        self::assertStringContainsString('tenant ('.TenantFilter::class.', parameter "tenant" not set) on '.Customer::class, $answer['error']['message']);
        self::assertStringNotContainsString('SELECT', json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertStringContainsString(TenantFilter::class, $answer['error']['message']);
        self::assertSame('unresolved_filter', $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['error']['code']);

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
        $answer = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c']);

        self::assertStringContainsString("tenant_id = '7'", $answer['data']['sql']);
        self::assertArrayNotHasKey('filters_not_applied', $answer['data']);
        self::assertStringNotContainsString('tenant', implode(' ', $answer['hints']));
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
            'would_add' => [['alias' => 'c', 'condition' => 'unknown: the filter needs its parameter "tenant", which is not set here', 'resolved' => false, 'missing_parameter' => 'tenant']],
        ]], $answer['data']['filters_not_applied']);
        self::assertStringContainsString('so not in this SQL: tenant ('.TenantFilter::class.', parameter "tenant" not set)', implode(' ', $answer['hints']));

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

    /**
     * @param array<string, mixed> $filter
     */
    #[TestWith([['class' => TenantFilter::class, 'enabled' => false]])]
    #[TestWith([['class' => TenantFilter::class, 'enabled' => true]])]
    #[TestWith([['class' => TenantFilter::class, 'enabled' => true, 'parameters' => ['tenant' => '7']]])]
    #[TestWith([['class' => ShyTenantFilter::class, 'enabled' => false]])]
    public function testTheDeveloperGivesTheValue(array $filter): void
    {
        $kernel = $this->kernel($filter, config: ['filters' => ['tenant' => ['tenant' => 42]]]);
        $answer = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c']);

        self::assertStringContainsString("tenant_id = '42'", $answer['data']['sql']);
        self::assertArrayNotHasKey('filters_not_applied', $answer['data']);
        $filters = array_column($answer['data']['sql_filters'][0]['filters'], null, 'name');
        self::assertSame('doctrine_mcp.filters', $filters['tenant']['enabled_by']);
        self::assertArrayNotHasKey('enabled_by', $filters['active']);
        self::assertStringContainsString('enables: tenant', implode(' ', $answer['hints']));

        // The first tool that is called finds the value, whichever it is.
        $kernel = $this->kernel($filter, config: ['filters' => ['tenant' => ['tenant' => 42]]]);
        $filters = array_column($this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['sql_filters'], null, 'name');
        self::assertSame("alias.tenant_id = '42'", $filters['tenant']['condition']);
    }

    /**
     * The value belongs to our tools: the application would otherwise work on one tenant without knowing it.
     */
    public function testTheApplicationKeepsItsOwnFilters(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => ['tenant' => 42]]]);
        $registry = $kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $manager = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        self::assertFalse($manager->getFilters()->isEnabled('tenant'));
    }

    public function testAFilterThatNeedsNoValue(): void
    {
        $kernel = $this->kernel(['class' => ActiveFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => null]]);
        $entities = $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['sql_filters'];

        self::assertIsArray($entities);
        self::assertSame(['active', 'tenant'], array_column($entities[0]['filters'], 'name'));
    }

    public function testAListOfValues(): void
    {
        $kernel = $this->kernel(['class' => TenantsFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => ['tenants' => [7, 42]]]]);

        self::assertStringContainsString("tenant_id IN ('7','42')", $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['sql']);
    }

    public function testTheValueMayComeFromTheEnvironment(): void
    {
        $config = ['filters' => ['tenant' => ['tenant' => '%env(default::DOCTRINE_MCP_TEST_TENANT)%']]];
        $filter = ['class' => TenantFilter::class, 'enabled' => false];
        $input = ['dql' => 'SELECT c FROM '.Customer::class.' c'];

        // Without the variable, the filter is left as the application has it.
        self::assertFalse($this->data($this->kernel($filter, config: $config), 'dql_to_sql', $input)['filters_not_applied'][0]['enabled']);

        $_ENV['DOCTRINE_MCP_TEST_TENANT'] = '42';
        try {
            self::assertStringContainsString("tenant_id = '42'", $this->data($this->kernel($filter, config: $config), 'dql_to_sql', $input)['sql']);
        } finally {
            unset($_ENV['DOCTRINE_MCP_TEST_TENANT']);
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    #[TestWith([['tenant' => '']])]
    #[TestWith([['tenant' => '  ']])]
    #[TestWith([['tenant' => ['7', '']]])]
    #[TestWith([['tenant' => 7, 'other' => '']])]
    public function testABlankValueIsNotAValue(array $values): void
    {
        $input = ['dql' => 'SELECT c FROM '.Customer::class.' c'];
        $answer = $this->answer($this->kernel(['class' => TenantFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => $values]]), 'dql_to_sql', $input);

        self::assertStringNotContainsString('tenant_id', $answer['data']['sql']);
        self::assertStringContainsString('so not in this SQL: tenant ('.TenantFilter::class.', parameter "tenant" not set)', implode(' ', $answer['hints']));

        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => true], config: ['filters' => ['tenant' => $values]]);
        self::assertSame('unresolved_filter', $this->answer($kernel, 'dql_to_sql', $input)['error']['code']);
    }

    public function testFalseAndZeroAreValues(): void
    {
        foreach ([false, 0, '0'] as $value) {
            $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => ['tenant' => $value]]]);

            self::assertStringContainsString("tenant_id = '0'", $this->data($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['sql']);
        }
    }

    /**
     * The developer gave a value, and the filter still waits: the name of the parameter shows the difference.
     */
    public function testAMisspelledParameterIsSeen(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => ['tenant_id' => 42]]]);
        $error = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['error'];

        self::assertSame('unresolved_filter', $error['code']);
        self::assertStringContainsString('parameter "tenant" not set', $error['message']);
    }

    /**
     * One value where the filter reads a list: no parameter is missing, so none is named.
     */
    public function testAFilterThatFailsForAnotherReason(): void
    {
        $kernel = $this->kernel(['class' => TenantsFilter::class, 'enabled' => false], config: ['filters' => ['tenant' => ['tenants' => 7]]]);
        $message = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['error']['message'];

        self::assertStringContainsString('tenant ('.TenantsFilter::class.') on '.Customer::class.' as "c"', $message);
        $filters = array_column($this->data($kernel, 'describe_entity', ['entity' => 'Customer'])['sql_filters'], null, 'name');
        self::assertStringStartsWith('unknown: the filter fails here', $filters['tenant']['condition']);
        self::assertArrayNotHasKey('missing_parameter', $filters['tenant']);
    }

    /**
     * A filter has one set of values for the whole query: what differs from one alias to the other is the filter.
     */
    public function testOneFilterHasItsValueAndTheOtherWaits(): void
    {
        $kernel = $this->boot(new TestKernel(['filters' => ['tenant' => ['tenant' => 42]]], url: 'pdo-sqlite:///:memory:', build: static function (ContainerBuilder $container): void {
            $container->loadFromExtension('doctrine', ['orm' => ['entity_managers' => ['default' => ['filters' => [
                'tenant' => ['class' => TenantFilter::class, 'enabled' => false],
                'tenants' => ['class' => TenantsFilter::class, 'enabled' => true],
            ]]]]]);
        }));
        $message = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT c FROM '.Customer::class.' c'])['error']['message'];

        self::assertStringContainsString('tenants ('.TenantsFilter::class.', parameter "tenants" not set)', $message);
        self::assertStringNotContainsString(TenantFilter::class, $message);
    }

    public function testEveryAliasThatLacksTheValueIsNamed(): void
    {
        $kernel = $this->kernel(['class' => TenantFilter::class, 'enabled' => true]);
        $message = $this->answer($kernel, 'dql_to_sql', ['dql' => 'SELECT a FROM '.Customer::class.' a, '.Customer::class.' b'])['error']['message'];

        self::assertStringContainsString('tenant ('.TenantFilter::class.', parameter "tenant" not set) on '.Customer::class.' as "a"', $message);
        self::assertStringContainsString('tenant ('.TenantFilter::class.', parameter "tenant" not set) on '.Customer::class.' as "b"', $message);
    }

    public function testAFilterThatDoesNotExistStopsTheContainer(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('no SQL filter named "tenat". Filters: active, tenant.');

        $this->kernel(['class' => TenantFilter::class], config: ['filters' => ['tenat' => ['tenant' => 42]]]);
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
     * @param array<string, mixed> $config of doctrine_mcp
     */
    private function kernel(array $tenant, string $url = 'pdo-sqlite:///:memory:', array $config = []): TestKernel
    {
        return $this->boot(new TestKernel($config, url: $url, build: static function (ContainerBuilder $container) use ($tenant): void {
            $container->loadFromExtension('doctrine', ['orm' => ['entity_managers' => ['default' => ['filters' => ['tenant' => $tenant]]]]]);
        }));
    }
}
