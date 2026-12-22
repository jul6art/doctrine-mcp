<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Command;

use Composer\InstalledVersions;
use Jul6Art\DoctrineMcp\Integration\Integration;
use Jul6Art\DoctrineMcp\Integration\IntegrationReport;
use Jul6Art\DoctrineMcp\Integration\IntegrationState;
use Jul6Art\DoctrineMcp\Query\ExplainConnection;
use Jul6Art\DoctrineMcp\Tool\ToolRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'doctrine-mcp:about', description: 'Shows the tools of this project and the state of each integration')]
final class AboutCommand extends Command
{
    private const array PACKAGES = ['jul6art/doctrine-mcp', 'symfony/framework-bundle', 'doctrine/orm', 'doctrine/dbal', 'mcp/sdk', 'symfony/ai-mate'];

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly IntegrationReport $report,
        private readonly ?ExplainConnection $explain = null,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'For a program. Does not open the database');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $versions = [];
        foreach (self::PACKAGES as $package) {
            if (InstalledVersions::isInstalled($package)) {
                $versions[$package] = InstalledVersions::getPrettyVersion($package) ?? 'unknown';
            }
        }

        if (true === $input->getOption('json')) {
            $output->writeln(json_encode([
                'versions' => $versions,
                'tools' => $this->tools->names(),
                'integrations' => array_map(static fn (Integration $integration): array => $integration->toArray() + ['remedy' => $integration->remedy()], $this->report->integrations),
                'explain' => $this->explain instanceof ExplainConnection,
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->title('doctrine-mcp');
        $io->definitionList(...array_map(static fn (string $package, string $version): array => [$package => $version], array_keys($versions), $versions));

        $io->section('Tools');
        $io->listing($this->tools->names());

        $io->section('Integrations');
        $io->table(['Package', 'State', 'What it adds', 'To activate it'], array_map(static fn (Integration $integration): array => [
            $integration->package,
            IntegrationState::Active === $integration->state ? '<info>active</info>' : $integration->state->value,
            $integration->adds,
            $integration->remedy() ?? '',
        ], $this->report->integrations));

        $io->section('explain');
        $this->explain($io);

        $started = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        if (is_numeric($started)) {
            $io->text(\sprintf('This command took %d ms, start of the application included: each call of a tool pays about as much.', (microtime(true) - (float) $started) * 1000));
        }

        return Command::SUCCESS;
    }

    private function explain(SymfonyStyle $io): void
    {
        if (!$this->explain instanceof ExplainConnection) {
            $io->text(['Off. To turn it on: doctrine_mcp.explain.enabled: true', '']);

            return;
        }

        try {
            $canWrite = $this->explain->canWrite();
        } catch (\Throwable) {
            $io->warning('On, but its database does not answer.');

            return;
        }
        match ($canWrite) {
            true => $io->warning('On, with an account that can write. Give doctrine_mcp.explain.connection an account without write privileges.'),
            false => $io->success('On, with an account that cannot write.'),
            null => $io->warning('On, but it works on PostgreSQL, MySQL and MariaDB only.'),
        };
    }
}
