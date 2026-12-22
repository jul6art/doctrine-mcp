<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Bridge;

use ApiPlatform\Symfony\Bundle\ApiPlatformBundle;
use Composer\InstalledVersions;
use Jul6Art\AuditBundle\AuditBundle;
use Jul6Art\CoreBundle\CoreBundle;
use Jul6Art\CoreBundle\Doctrine\SoftDeleteFilter;
use Jul6Art\CoreBundle\Doctrine\Type\EncryptedStringType;
use Jul6Art\DoctrineMcp\Bridge\DevTools\WorkflowEnricher;
use Jul6Art\DoctrineMcp\Integration\IntegrationReport;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Bridge\ActivityLog;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Bridge\Contract;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;
use Jul6Art\DoctrineMcp\Tests\TestProject;
use Jul6Art\PushBundle\PushBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Each bridge with its real package. These packages need the latest PHP: without them, the rest of the suite proves that
 * nothing else depends on them.
 */
final class BridgesTest extends KernelCase
{
    public function testTheRealBundles(): void
    {
        self::need('jul6art/core-bundle', 'jul6art/audit-bundle', 'jul6art/push-bundle');
        $kernel = $this->boot(new TestKernel(
            ['integrations' => ['core' => true, 'audit' => true, 'push' => true]],
            [SecurityBundle::class, CoreBundle::class, AuditBundle::class, PushBundle::class],
            ['framework' => ['translator' => true], 'audit' => ['log_class' => ActivityLog::class], 'security' => ['firewalls' => ['main' => ['security' => false]]]],
            build: static function (ContainerBuilder $container): void {
                self::contracts($container);
                $container->register('mercure.hub.default', \stdClass::class);
            },
        ));

        $marks = array_column($this->data($kernel, 'describe_entity', ['entity' => Contract::class])['marks'], null, 'name');

        self::assertSame('iban', $marks['encrypted']['property']);
        self::assertSame('deletedAt', $marks['soft_delete']['property']);
        self::assertStringContainsString('"-3 months"', $marks['purgeable']['meaning']);
        self::assertStringContainsString('creations, updates, except for iban', $marks['audited']['meaning']);
        self::assertStringContainsString('leaves NO trace', $marks['audited']['meaning']);
        self::assertStringContainsString('Watched fields: title', $marks['broadcast']['meaning']);
        self::assertStringContainsString('stdClass on postUpdate', $marks['async_events']['meaning']);

        self::assertArrayNotHasKey('marks', $this->data($kernel, 'describe_entity', ['entity' => 'Tag']));
    }

    public function testApiPlatform(): void
    {
        self::need('api-platform/symfony', 'jul6art/core-bundle');
        $kernel = $this->boot(new TestKernel(
            ['integrations' => ['api_platform' => true]],
            [ApiPlatformBundle::class],
            ['framework' => ['property_access' => true, 'validation' => true, 'router' => ['resource' => '.', 'type' => 'api_platform', 'utf8' => true]], 'api_platform' => ['title' => 'Test', 'mercure' => ['enabled' => false], 'messenger' => ['enabled' => false], 'mapping' => ['paths' => [__DIR__.'/../Fixtures/Bridge']]]],
            build: self::contracts(...),
        ));

        $marks = array_column($this->data($kernel, 'describe_entity', ['entity' => 'Contract'])['marks'], 'meaning', 'name');

        self::assertStringContainsString('GET /contracts/{id}', $marks['api_resource']);
        self::assertStringContainsString('Filters: title', $marks['api_resource']);
    }

    public function testDevTools(): void
    {
        $project = new TestProject();
        $entity = new EntityModel(Contract::class, 'default', 'contract', [], [], file: $project->directory.'/src/Entity/Book.php');
        $project->write('devtools.php', <<<'PHP'
            <?php
            file_put_contents('called', json_encode($argv));
            echo json_encode(['warnings' => [], 'uncovered' => [], 'workflows' => array_map(static fn (int $i): array => ['id' => 'r'.$i, 'title' => 'GET /'.$i, 'page' => 'docs/'.$i.'.md'], range(1, 22))]);
            PHP);
        $enricher = new WorkflowEnricher($project->directory, [\PHP_BINARY, 'devtools.php']);

        self::assertSame([], [...$enricher->enrich($entity)], 'A project without .devtools/ is not asked.');
        self::assertFileDoesNotExist($project->directory.'/called');

        $project->write('.devtools/index.xml', '');
        $marks = [...$enricher->enrich($entity)];
        self::assertCount(1, $marks);
        self::assertStringContainsString('GET /1 (docs/1.md); GET /2', $marks[0]->meaning);
        self::assertStringContainsString('and 2 more', $marks[0]->meaning);

        // The real one: this project was never inspected, and that is not an error of ours.
        if (InstalledVersions::isInstalled('jul6art/devtools')) {
            self::assertSame([], [...new WorkflowEnricher($project->directory)->enrich($entity)]);
        }
        $project->remove();
    }

    public function testDevToolsIsActiveOnceInstalled(): void
    {
        $report = $this->boot()->getContainer()->get(IntegrationReport::class);
        self::assertInstanceOf(IntegrationReport::class, $report);
        $devtools = array_find($report->integrations, static fn ($integration): bool => 'devtools' === $integration->name);

        self::assertSame(InstalledVersions::isInstalled('jul6art/devtools') ? 'active' : 'not_installed', $devtools?->state->value);
    }

    private static function contracts(ContainerBuilder $container): void
    {
        $container->loadFromExtension('doctrine', [
            'dbal' => ['types' => ['encrypted_string' => EncryptedStringType::class]],
            'orm' => ['entity_managers' => ['default' => [
                'mappings' => ['Contracts' => ['type' => 'attribute', 'dir' => __DIR__.'/../Fixtures/Bridge', 'prefix' => 'Jul6Art\DoctrineMcp\Tests\Fixtures\Bridge', 'is_bundle' => false]],
                'filters' => ['soft_delete' => ['class' => SoftDeleteFilter::class, 'enabled' => true]],
            ]]],
        ]);
    }

    private static function need(string ...$packages): void
    {
        foreach ($packages as $package) {
            if (!InstalledVersions::isInstalled($package)) {
                self::markTestSkipped($package.' is not installed: it needs the latest PHP.');
            }
        }
    }
}
