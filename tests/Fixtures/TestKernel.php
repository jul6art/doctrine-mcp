<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Jul6Art\DoctrineMcp\DoctrineMcpBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    public const string UNREACHABLE = 'pdo-pgsql://nobody:s3cret@127.0.0.1:1/none?serverVersion=16';

    /**
     * @param array<string, mixed>                    $config       of doctrine_mcp
     * @param list<class-string<BundleInterface>>     $extraBundles besides ours, Doctrine's and the framework
     * @param array<string, array<string, mixed>>     $extensions   the configuration of other bundles
     * @param (\Closure(ContainerBuilder): void)|null $build
     */
    public function __construct(
        private readonly array $config = [],
        private readonly array $extraBundles = [],
        private readonly array $extensions = [],
        private readonly string $url = self::UNREACHABLE,
        private readonly ?\Closure $build = null,
        private readonly string $entities = 'Entity',
    ) {
        parent::__construct('test', true);
    }

    #[\Override]
    public function registerBundles(): iterable
    {
        foreach ([FrameworkBundle::class, DoctrineBundle::class, ...$this->extraBundles, DoctrineMcpBundle::class] as $bundle) {
            yield new $bundle();
        }
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/doctrine-mcp-tests/'.getmypid().'/'.spl_object_id($this);
    }

    #[\Override]
    public function getLogDir(): string
    {
        return $this->getCacheDir();
    }

    #[\Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['secret' => 'test', 'test' => true, 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);
            $container->loadFromExtension('doctrine', [
                'dbal' => ['connections' => ['default' => ['url' => $this->url], 'archive' => ['url' => $this->url]]],
                'orm' => ['entity_managers' => [
                    'default' => [
                        'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
                        'mappings' => ['App' => self::mapping($this->entities)],
                        'filters' => ['active' => ['class' => ActiveFilter::class, 'enabled' => true]],
                    ],
                    'archive' => ['connection' => 'archive', 'mappings' => ['Archive' => self::mapping('Archive')]],
                ]],
            ]);
            $container->loadFromExtension('doctrine_mcp', $this->config);
            foreach ($this->extensions as $name => $config) {
                $container->loadFromExtension($name, $config);
            }
            $container->autowire(IndexingListener::class)->setAutoconfigured(true);
            $container->autowire(PersonalDataEnricher::class)->setAutoconfigured(true);
            if ($this->build instanceof \Closure) {
                ($this->build)($container);
            }
        });
    }

    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        // The tests read private services.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with($id, 'Jul6Art\\DoctrineMcp')) {
                        $definition->setPublic(true);
                    }
                }
            }
        }, PassConfig::TYPE_BEFORE_REMOVING);
    }

    public function clean(): void
    {
        $this->shutdown();
        new Filesystem()->remove($this->getCacheDir());
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapping(string $directory): array
    {
        return ['type' => 'attribute', 'dir' => __DIR__.'/'.$directory, 'prefix' => __NAMESPACE__.'\\'.str_replace('/', '\\', $directory), 'is_bundle' => false];
    }
}
