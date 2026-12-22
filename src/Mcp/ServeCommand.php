<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mcp;

use Jul6Art\DoctrineMcp\Runner\ConsoleRunner;
use Mcp\Server\Transport\StdioTransport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'serve', description: 'Runs the MCP server on the standard input and output')]
final class ServeCommand extends Command
{
    public function __construct(private readonly string $directory)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('console', null, InputOption::VALUE_REQUIRED, 'How to run the console of the application, for example "docker compose exec -T php bin/console"')
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Seconds before a call is given up', '30');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $console = $input->getOption('console');
        $timeout = $input->getOption('timeout');
        if (!\is_string($timeout) || !ctype_digit($timeout) || '0' === $timeout) {
            throw new \InvalidArgumentException('--timeout must be a number of seconds.');
        }

        ServerFactory::create(new ConsoleRunner(
            $this->directory,
            \is_string($console) ? ConsoleRunner::split($console) : [\PHP_BINARY, 'bin/console'],
            (int) $timeout,
        ))->build()->run(new StdioTransport());

        return Command::SUCCESS;
    }
}
