<?php

declare(strict_types=1);

use Jul6Art\DoctrineMcp\Query\DqlTranslator;
use Jul6Art\DoctrineMcp\Query\ExplainConnection;
use Jul6Art\DoctrineMcp\Query\ExplainTool;
use Jul6Art\DoctrineMcp\Query\Managers;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// Loaded only when doctrine_mcp.explain.enabled is true.
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(ExplainConnection::class)->args([service('doctrine'), param('doctrine_mcp.explain.connection')]);
    $services->set(ExplainTool::class)
        ->args([service(DqlTranslator::class), service(Managers::class), service('doctrine'), service(ExplainConnection::class), param('doctrine_mcp.explain.timeout')])
        ->tag('doctrine_mcp.tool');
};
