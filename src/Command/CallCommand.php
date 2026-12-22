<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Command;

use Jul6Art\DoctrineMcp\Tool\Envelope;
use Jul6Art\DoctrineMcp\Tool\ToolException;
use Jul6Art\DoctrineMcp\Tool\ToolRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'doctrine-mcp:call', description: 'Calls a tool and prints its answer in JSON', help: <<<'TXT'
    Example: <info>%command.full_name% describe_entity --input='{"entity": "Invoice"}' --pretty</info>
    TXT)]
final class CallCommand extends Command
{
    public function __construct(private readonly ToolRegistry $tools)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('tool', InputArgument::REQUIRED, 'The tool', null, $this->tools->names(...))
            ->addOption('input', null, InputOption::VALUE_REQUIRED, 'Its arguments, as a JSON object', '{}')
            ->addOption('pretty', null, InputOption::VALUE_NONE, 'On several lines, for a human');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tool = $input->getArgument('tool');
        $json = $input->getOption('input');
        \assert(\is_string($tool) && \is_string($json));

        $values = json_decode($json, true);
        $envelope = \is_array($values)
            ? $this->tools->call($tool, $values)
            : Envelope::failure($tool, new ToolException('invalid_input', 'The input is not a JSON object.', 'Example: --input=\'{"entity": "Invoice"}\'.'));

        // Raw: a class name must not be read as a console tag.
        $output->writeln($envelope->toJson(true === $input->getOption('pretty')), OutputInterface::OUTPUT_RAW);

        return $envelope->ok ? Command::SUCCESS : Command::FAILURE;
    }
}
