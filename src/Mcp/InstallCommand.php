<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mcp;

use Jul6Art\DoctrineMcp\Runner\ConsoleRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'install', description: 'Adds the server to the .mcp.json of the project')]
final class InstallCommand extends Command
{
    public const string NAME = 'doctrine';

    public function __construct(private readonly string $directory)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('console', null, InputOption::VALUE_REQUIRED, 'How to run the console of the application, for example "docker compose exec -T php bin/console"')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Replaces a server that already has the same name');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = $this->directory.'/.mcp.json';

        // Objects, not arrays: an empty object of another server must stay one.
        $config = is_file($file) ? json_decode((string) file_get_contents($file)) : new \stdClass();
        if (!$config instanceof \stdClass || !($config->mcpServers ??= new \stdClass()) instanceof \stdClass) {
            $io->error('.mcp.json is not valid. It was left as it is.');

            return Command::FAILURE;
        }

        $arguments = ['serve'];
        $console = $input->getOption('console');
        if (\is_string($console)) {
            ConsoleRunner::split($console);
            $arguments[] = '--console='.$console;
        }
        $server = (object) ['command' => 'vendor/bin/doctrine-mcp', 'args' => $arguments];

        $existing = $config->mcpServers->{self::NAME} ?? null;
        if (null !== $existing && $existing != $server && true !== $input->getOption('force')) {
            $io->error(\sprintf('.mcp.json already has a server named "%s". It was left as it is: use --force to replace it.', self::NAME));

            return Command::FAILURE;
        }

        $config->mcpServers->{self::NAME} = $server;
        file_put_contents($file, json_encode($config, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
        $io->success('Added to .mcp.json. Restart your coding agent from this directory, and accept the server.');

        return Command::SUCCESS;
    }
}
