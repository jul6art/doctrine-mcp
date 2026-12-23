<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\Symfony;

use Doctrine\ORM\Query\Filter\SQLFilter;
use Jul6Art\DoctrineMcp\Mapping\FilterValues;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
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

        // A misspelled name would leave the filter without its value, and nobody would know why.
        /** @var array<string, mixed> $values */
        $values = $container->getParameter(FilterValues::PARAMETER);
        $names = array_keys(array_merge(...array_values($filters)));
        foreach (array_diff(array_keys($values), $names) as $unknown) {
            throw new InvalidConfigurationException(\sprintf('doctrine_mcp.filters: there is no SQL filter named "%s". Filters: %s.', $unknown, [] === $names ? 'none' : implode(', ', $names)));
        }
    }
}
