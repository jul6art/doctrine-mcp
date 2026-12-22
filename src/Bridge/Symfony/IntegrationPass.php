<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\Symfony;

use Composer\InstalledVersions;
use Jul6Art\DoctrineMcp\Integration\Integration;
use Jul6Art\DoctrineMcp\Integration\IntegrationState;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps the bridges whose package is installed, enabled in this environment and configured. Removes the others.
 *
 * It only reads strings: naming an optional class here would defeat its purpose.
 */
final class IntegrationPass implements CompilerPassInterface
{
    public const string TAG = 'doctrine_mcp.integration';
    public const string MODES = 'doctrine_mcp.integrations';
    public const string STATES = 'doctrine_mcp.integration_states';

    /**
     * Above the 100 of Symfony's autoconfiguration, which opens the class of each service. A bridge may extend a class that
     * is not installed: it has to be gone before anything looks at it.
     */
    public const int PRIORITY = 200;

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::MODES)) {
            return;
        }

        /** @var array<string, 'auto'|bool> $modes */
        $modes = $container->getParameter(self::MODES);
        /** @var array<string, class-string> $bundles */
        $bundles = $container->getParameter('kernel.bundles');
        $integrations = [];

        /** @var array<string, list<array{integration: string, package: string, adds: string, bundle?: string, service?: string}>> $tagged */
        $tagged = $container->findTaggedServiceIds(self::TAG);
        foreach ($tagged as $id => [$tag]) {
            $name = $tag['integration'];
            $mode = $modes[$name] ?? 'auto';
            $bundle = $tag['bundle'] ?? null;
            $service = $tag['service'] ?? null;
            $integration = new Integration($name, $tag['package'], $bundle, $service, $tag['adds'], match (true) {
                false === $mode => IntegrationState::Disabled,
                null === $bundle && !InstalledVersions::isInstalled($tag['package']) => IntegrationState::NotInstalled,
                null !== $bundle && !\in_array($bundle, $bundles, true) => InstalledVersions::isInstalled($tag['package']) ? IntegrationState::NotRegistered : IntegrationState::NotInstalled,
                null !== $service && !$container->has($service) => IntegrationState::NotConfigured,
                default => IntegrationState::Active,
            });

            if (true === $mode && IntegrationState::Active !== $integration->state) {
                throw new \LogicException(\sprintf('doctrine_mcp.integrations.%s is true, but the integration is "%s". %s.', $name, $integration->state->value, $integration->remedy()));
            }

            if (IntegrationState::Active !== $integration->state) {
                $container->removeDefinition($id);
            }

            $integrations[$name] = $integration->toArray();
        }

        ksort($integrations);
        $container->setParameter(self::STATES, array_values($integrations));
    }
}
