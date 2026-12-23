<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests;

use Symfony\Component\Filesystem\Filesystem;

/**
 * A small Symfony application in a directory of its own, that a test can break and repair.
 */
final readonly class TestProject
{
    public string $directory;

    public function __construct(string $extra = '', string $orm = '[]')
    {
        $this->directory = sys_get_temp_dir().'/doctrine-mcp project-'.getmypid().'-'.bin2hex(random_bytes(4));
        $autoload = var_export(__DIR__.'/../vendor/autoload.php', true);

        $this->write('bin/console', <<<PHP
            <?php
            use App\\Kernel;
            use Symfony\\Bundle\\FrameworkBundle\\Console\\Application;
            use Symfony\\Component\\Console\\Input\\ArgvInput;
            \$loader = require {$autoload};
            \$loader->addPsr4('App\\\\', dirname(__DIR__).'/src');
            new Application(new Kernel('dev', true))->run(new ArgvInput());
            PHP);
        $this->write('src/Kernel.php', <<<PHP
            <?php
            namespace App;
            use Symfony\\Bundle\\FrameworkBundle\\Kernel\\MicroKernelTrait;
            use Symfony\\Component\\DependencyInjection\\Loader\\Configurator\\ContainerConfigurator;
            class Kernel extends \\Symfony\\Component\\HttpKernel\\Kernel
            {
                use MicroKernelTrait;
                public function registerBundles(): iterable
                {
                    yield new \\Symfony\\Bundle\\FrameworkBundle\\FrameworkBundle();
                    yield new \\Doctrine\\Bundle\\DoctrineBundle\\DoctrineBundle();
                    yield new \\Jul6Art\\DoctrineMcp\\DoctrineMcpBundle();
                }
                public function getProjectDir(): string { return dirname(__DIR__); }
                private function configureContainer(ContainerConfigurator \$container): void
                {
                    \$container->extension('framework', ['secret' => 'x', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);
                    \$container->extension('doctrine', ['dbal' => ['url' => 'pdo-sqlite:///'.dirname(__DIR__).'/app.db'], 'orm' => {$orm} + ['mappings' => ['App' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'App\\Entity', 'is_bundle' => false]]]]);
                    {$extra}
                }
            }
            PHP);
        $this->entity();
    }

    public function entity(string $code = ''): void
    {
        $this->write('src/Entity/Book.php', <<<PHP
            <?php
            namespace App\\Entity;
            use Doctrine\\ORM\\Mapping as ORM;
            #[ORM\\Entity]
            class Book
            {
                #[ORM\\Id, ORM\\Column]
                public int \$id = 0;
                {$code}
            }
            PHP);
    }

    public function write(string $file, string $content): void
    {
        new Filesystem()->dumpFile($this->directory.'/'.$file, $content);
    }

    public function remove(): void
    {
        new Filesystem()->remove($this->directory);
    }
}
