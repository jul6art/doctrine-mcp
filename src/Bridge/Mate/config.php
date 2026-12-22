<?php

declare(strict_types=1);

use Jul6Art\DoctrineMcp\Bridge\Mate\DoctrineTools;
use Jul6Art\DoctrineMcp\Runner\ConsoleRunner;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// Read by Mate, in its own container.
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        // One argument per item. For Docker: ['docker', 'compose', 'exec', '-T', 'php', 'bin/console']
        ->set('doctrine_mcp.console', [\PHP_BINARY, 'bin/console']);

    $container->services()
        ->set(ConsoleRunner::class)->args(['%mate.root_dir%', '%doctrine_mcp.console%'])
        ->set(DoctrineTools::class)->args([service(ConsoleRunner::class)]);
};
