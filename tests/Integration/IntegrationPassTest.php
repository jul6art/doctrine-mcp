<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Integration;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Jul6Art\DoctrineMcp\Bridge\Symfony\IntegrationPass;
use Jul6Art\DoctrineMcp\Integration\IntegrationReport;
use Jul6Art\DoctrineMcp\Integration\IntegrationState;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\Integration\Fixtures\OrphanBridge;
use Jul6Art\DoctrineMcp\Tests\KernelCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

final class IntegrationPassTest extends KernelCase
{
    /**
     * @param array<string, mixed>                $config
     * @param list<class-string<BundleInterface>> $bundles
     * @param array<string, string>               $tag
     */
    #[DataProvider('provideStates')]
    public function testEachState(IntegrationState $expected, array $config, array $bundles, array $tag): void
    {
        $kernel = $this->boot(new TestKernel($config, $bundles, build: self::bridge($tag)));

        self::assertSame($expected, self::state($kernel, 'migrations'));
        // OrphanBridge cannot be loaded: a container that kept it would not compile, whatever the state.
    }

    /**
     * @return iterable<string, array{IntegrationState, array<string, mixed>, list<class-string<BundleInterface>>, array<string, string>}>
     */
    public static function provideStates(): iterable
    {
        yield 'bundle on' => [IntegrationState::Active, [], [DoctrineMigrationsBundle::class], []];
        yield 'bundle off' => [IntegrationState::NotRegistered, [], [], []];
        yield 'turned off' => [IntegrationState::Disabled, ['integrations' => ['migrations' => false]], [DoctrineMigrationsBundle::class], []];
    }

    public function testAMissingServiceIsNotConfigured(): void
    {
        $kernel = $this->boot(new TestKernel(extraBundles: [DoctrineMigrationsBundle::class], build: self::bridge(['integration' => 'orphan', 'package' => 'doctrine/orm', 'service' => 'nope'])));

        self::assertSame(IntegrationState::NotConfigured, self::state($kernel, 'orphan'));
    }

    /**
     * Red as soon as the priority goes below the 100 of Symfony's own autoconfiguration.
     */
    public function testABridgeWhoseParentDoesNotExistIsRemovedBeforeAnythingOpensIt(): void
    {
        $kernel = $this->boot(new TestKernel(build: self::bridge(['integration' => 'orphan', 'package' => 'acme/unknown-package'])));

        self::assertSame(IntegrationState::NotInstalled, self::state($kernel, 'orphan'));
    }

    public function testARequiredIntegrationThatIsMissingStopsTheCompilation(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('doctrine_mcp.integrations.migrations is true, but the integration is "not_registered". Enable '.DoctrineMigrationsBundle::class.'::class');

        $this->boot(new TestKernel(['integrations' => ['migrations' => true]]));
    }

    public function testAToolThatDependsOnAPackageIsOnlyThereWithIt(): void
    {
        self::assertSame('tool_unavailable', $this->answer($this->boot(), 'pending_migrations')['error']['code'] ?? null);
    }

    private static function state(TestKernel $kernel, string $name): ?IntegrationState
    {
        $report = $kernel->getContainer()->get(IntegrationReport::class);
        self::assertInstanceOf(IntegrationReport::class, $report);

        return array_find($report->integrations, static fn ($integration): bool => $integration->name === $name)?->state;
    }

    /**
     * @param array<string, string> $tag
     *
     * @return \Closure(ContainerBuilder): void
     */
    private static function bridge(array $tag): \Closure
    {
        return static function (ContainerBuilder $container) use ($tag): void {
            if ([] !== $tag) {
                $container->register(OrphanBridge::class)->setAutoconfigured(true)->setAutowired(true)->setPublic(true)
                    ->addTag(IntegrationPass::TAG, ['adds' => 'Nothing'] + $tag);
            }
        };
    }
}
