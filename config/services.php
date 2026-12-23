<?php

declare(strict_types=1);

use Jul6Art\DoctrineMcp\Bridge\ApiPlatform\ApiPlatformEnricher;
use Jul6Art\DoctrineMcp\Bridge\AuditBundle\AuditEnricher;
use Jul6Art\DoctrineMcp\Bridge\CoreBundle\CoreEnricher;
use Jul6Art\DoctrineMcp\Bridge\DevTools\WorkflowEnricher;
use Jul6Art\DoctrineMcp\Bridge\PushBundle\PushEnricher;
use Jul6Art\DoctrineMcp\Bridge\Symfony\ConfiguredFiltersPass;
use Jul6Art\DoctrineMcp\Bridge\Symfony\EventListenerPass;
use Jul6Art\DoctrineMcp\Bridge\Symfony\IntegrationPass;
use Jul6Art\DoctrineMcp\Command\AboutCommand;
use Jul6Art\DoctrineMcp\Command\CallCommand;
use Jul6Art\DoctrineMcp\Integration\IntegrationReport;
use Jul6Art\DoctrineMcp\Mapping\DescribeEntityTool;
use Jul6Art\DoctrineMcp\Mapping\EntityFinder;
use Jul6Art\DoctrineMcp\Mapping\FilterReader;
use Jul6Art\DoctrineMcp\Mapping\FilterValues;
use Jul6Art\DoctrineMcp\Mapping\FindColumnTool;
use Jul6Art\DoctrineMcp\Mapping\ListEntitiesTool;
use Jul6Art\DoctrineMcp\Mapping\MappingReader;
use Jul6Art\DoctrineMcp\Mapping\RelationGraphTool;
use Jul6Art\DoctrineMcp\Query\DqlToSqlTool;
use Jul6Art\DoctrineMcp\Query\DqlTranslator;
use Jul6Art\DoctrineMcp\Query\ExplainConnection;
use Jul6Art\DoctrineMcp\Query\Managers;
use Jul6Art\DoctrineMcp\Schema\DatabaseWriters;
use Jul6Art\DoctrineMcp\Schema\PendingMigrationsTool;
use Jul6Art\DoctrineMcp\Schema\SchemaDriftTool;
use Jul6Art\DoctrineMcp\Tool\ToolRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(MappingReader::class)->args([service('doctrine')]);
    $services->set(FilterValues::class)->args([param(FilterValues::PARAMETER)]);
    $services->set(FilterReader::class)->args([service('doctrine'), param(ConfiguredFiltersPass::PARAMETER), service(FilterValues::class)]);
    $services->set(EntityFinder::class)->args([service(MappingReader::class)]);
    $services->set(DatabaseWriters::class)->args([service('doctrine')]);
    $services->set(Managers::class)->args([service('doctrine')]);
    $services->set(DqlTranslator::class)->args([service(Managers::class), service(FilterReader::class), service(FilterValues::class)]);

    $services->set(ListEntitiesTool::class)->args([service(MappingReader::class)])->tag('doctrine_mcp.tool');
    $services->set(DescribeEntityTool::class)
        ->args([service(EntityFinder::class), service(FilterReader::class), tagged_iterator('doctrine_mcp.enricher'), param(EventListenerPass::PARAMETER), service(DatabaseWriters::class)])
        ->tag('doctrine_mcp.tool');
    $services->set(FindColumnTool::class)->args([service(MappingReader::class)])->tag('doctrine_mcp.tool');
    $services->set(RelationGraphTool::class)->args([service(MappingReader::class), service(EntityFinder::class)])->tag('doctrine_mcp.tool');
    $services->set(DqlToSqlTool::class)->args([service(DqlTranslator::class)])->tag('doctrine_mcp.tool');
    $services->set(SchemaDriftTool::class)
        ->args([service(Managers::class), service('doctrine.migrations.dependency_factory')->nullOnInvalid()])
        ->tag('doctrine_mcp.tool');

    $services->set(ToolRegistry::class)->args([tagged_iterator('doctrine_mcp.tool')]);
    $services->set(IntegrationReport::class)->args([param(IntegrationPass::STATES)]);
    $services->set(CallCommand::class)->args([service(ToolRegistry::class)])->tag('console.command');
    $services->set(AboutCommand::class)
        ->args([service(ToolRegistry::class), service(IntegrationReport::class), service(ExplainConnection::class)->nullOnInvalid()])
        ->tag('console.command');

    // Optional packages. Each service is written here and never loaded from a directory: its class may not be loadable.
    // IntegrationPass removes those that cannot work.
    $services->set(PendingMigrationsTool::class)
        ->args([service('doctrine.migrations.dependency_factory')])
        ->tag('doctrine_mcp.tool')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'migrations',
            'package' => 'doctrine/doctrine-migrations-bundle',
            'bundle' => 'Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle',
            'service' => 'doctrine.migrations.dependency_factory',
            'adds' => 'The pending_migrations tool',
        ]);
    $services->set(ApiPlatformEnricher::class)
        ->args([service('api_platform.metadata.resource.name_collection_factory'), service('api_platform.metadata.resource.metadata_collection_factory')])
        ->tag('doctrine_mcp.enricher')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'api_platform',
            'package' => 'api-platform/symfony',
            'bundle' => 'ApiPlatform\Symfony\Bundle\ApiPlatformBundle',
            'service' => 'api_platform.metadata.resource.metadata_collection_factory',
            'adds' => 'The operations and the filters that expose an entity',
        ]);
    $services->set(CoreEnricher::class)
        ->tag('doctrine_mcp.enricher')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'core',
            'package' => 'jul6art/core-bundle',
            'bundle' => 'Jul6Art\CoreBundle\CoreBundle',
            'adds' => 'Encrypted fields, soft-deleted entities, purge rules',
        ]);
    $services->set(AuditEnricher::class)
        ->tag('doctrine_mcp.enricher')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'audit',
            'package' => 'jul6art/audit-bundle',
            'bundle' => 'Jul6Art\AuditBundle\AuditBundle',
            'adds' => 'Audited entities, and the warning that a bulk update leaves no trace',
        ]);
    $services->set(PushEnricher::class)
        ->tag('doctrine_mcp.enricher')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'push',
            'package' => 'jul6art/push-bundle',
            'bundle' => 'Jul6Art\PushBundle\PushBundle',
            'adds' => 'Entities broadcast in real time',
        ]);
    // A command-line tool: being installed is enough.
    $services->set(WorkflowEnricher::class)
        ->args([param('kernel.project_dir')])
        ->tag('doctrine_mcp.enricher')
        ->tag(IntegrationPass::TAG, [
            'integration' => 'devtools',
            'package' => 'jul6art/devtools',
            'adds' => 'The documented workflows that a change to an entity reaches',
        ]);
};
