<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\Symfony;

use Doctrine\ORM\Query\Filter\SQLFilter;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Notes the SQL filters of each entity manager. Doctrine only lists those that are enabled, and an application often enables
 * one during a request: the console never sees it.
 */
final class ConfiguredFiltersPass implements CompilerPassInterface
{
    public const string PARAMETER = 'doctrine_mcp.configured_filters';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('doctrine.entity_managers')) {
            return;
        }

        $filters = [];
        /** @var array<string, string> $managers */
        $managers = $container->getParameter('doctrine.entity_managers');
        foreach (array_keys($managers) as $manager) {
            $id = \sprintf('doctrine.orm.%s_configuration', $manager);
            if (!$container->hasDefinition($id)) {
                continue;
            }
            /** @var array{string, array<array-key, mixed>} $call */
            foreach ($container->getDefinition($id)->getMethodCalls() as $call) {
                [$method, $arguments] = $call;
                if ('addFilter' !== $method) {
                    continue;
                }
                [$name, $class] = array_map($container->getParameterBag()->resolveValue(...), array_values($arguments));
                if (\is_string($name) && \is_string($class) && is_subclass_of($class, SQLFilter::class)) {
                    $filters[$manager][$name] = $class;
                }
            }
        }

        $container->setParameter(self::PARAMETER, $filters);
    }
}
