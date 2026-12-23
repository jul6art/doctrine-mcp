<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp;

use Jul6Art\DoctrineMcp\Bridge\Symfony\ConfiguredFiltersPass;
use Jul6Art\DoctrineMcp\Bridge\Symfony\EventListenerPass;
use Jul6Art\DoctrineMcp\Bridge\Symfony\IntegrationPass;
use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\FilterValues;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * At the root of the namespace on purpose: Symfony Flex looks nowhere else to enable a bundle.
 */
final class DoctrineMcpBundle extends AbstractBundle
{
    public const array INTEGRATIONS = ['api_platform', 'audit', 'core', 'devtools', 'migrations', 'push'];

    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode()->children();

        $integrations = $root->arrayNode('integrations')->addDefaultsIfNotSet()->children();
        foreach (self::INTEGRATIONS as $name) {
            $integrations->enumNode($name)
                ->info('auto: used when present. true: required, the container does not compile without it. false: never.')
                ->values(['auto', true, false])
                ->defaultValue('auto');
        }
        $integrations->end()->end();

        // The names are kept as written, and "name" itself may be a parameter of a filter.
        $root->arrayNode('filters')
            ->info('The SQL filters that the application only enables during a request, with the values it gives them, by filter then by parameter. Only our tools see them.')
            ->example(['tenant' => ['tenant_id' => '%env(default::DOCTRINE_MCP_TENANT)%']])
            ->normalizeKeys(false)
            ->useAttributeAsKey('doctrine_mcp_filter')
            ->arrayPrototype()
                ->normalizeKeys(false)
                ->useAttributeAsKey('doctrine_mcp_parameter')
                ->variablePrototype()
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => \is_array($value) ? [] === $value || !array_is_list($value) || array_any($value, static fn (mixed $item): bool => !\is_scalar($item)) : null !== $value && !\is_scalar($value))
                        ->thenInvalid('A SQL filter takes a scalar or a list of scalars, not %s.');

        $explain = $root->arrayNode('explain')->canBeEnabled()->children();
        $explain->scalarNode('connection')
            ->info('The DBAL connection whose settings are used. Give it an account without write privileges.')
            ->defaultNull();
        $explain->integerNode('timeout')->info('Seconds before the database gives up on a plan.')->min(1)->max(60)->defaultValue(5);
        $explain->end()->end();

        $root->end();
    }

    /**
     * @param array{integrations: array<string, 'auto'|bool>, filters: array<string, array<string, scalar|list<scalar>|null>>, explain: array{enabled: bool, connection: string|null, timeout: int}} $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter(IntegrationPass::MODES, $config['integrations']);
        $builder->setParameter(IntegrationPass::STATES, []);
        $builder->setParameter(EventListenerPass::PARAMETER, []);
        $builder->setParameter(ConfiguredFiltersPass::PARAMETER, []);
        $builder->setParameter(FilterValues::PARAMETER, $config['filters']);
        $builder->registerForAutoconfiguration(EntityEnricherInterface::class)->addTag('doctrine_mcp.enricher');

        $container->import('../config/services.php');
        if ($config['explain']['enabled']) {
            $builder->setParameter('doctrine_mcp.explain.connection', $config['explain']['connection']);
            $builder->setParameter('doctrine_mcp.explain.timeout', $config['explain']['timeout']);
            $container->import('../config/explain.php');
        }
    }

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new IntegrationPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, IntegrationPass::PRIORITY);
        $container->addCompilerPass(new EventListenerPass());
        $container->addCompilerPass(new ConfiguredFiltersPass());
    }
}
