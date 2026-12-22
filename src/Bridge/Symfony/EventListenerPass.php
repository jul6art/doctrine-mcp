<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\Symfony;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Notes the Doctrine listeners that run for every entity: the mapping does not know them. Those of Doctrine and Symfony
 * themselves are left out.
 */
final class EventListenerPass implements CompilerPassInterface
{
    public const string PARAMETER = 'doctrine_mcp.event_listeners';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $listeners = [];
        /** @var array<string, list<array{event?: string}>> $tagged */
        $tagged = $container->findTaggedServiceIds('doctrine.event_listener');
        foreach ($tagged as $id => $tags) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);
            if (!\is_string($class) || 1 === preg_match('/^(Doctrine|Symfony)\\\\/', $class)) {
                continue;
            }
            foreach ($tags as $tag) {
                if (isset($tag['event'])) {
                    $listeners[] = ['event' => $tag['event'], 'class' => $class];
                }
            }
        }

        $container->setParameter(self::PARAMETER, $listeners);
    }
}
