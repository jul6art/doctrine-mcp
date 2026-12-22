<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Runner;

use Jul6Art\DoctrineMcp\Security\Redactor;
use Jul6Art\DoctrineMcp\Tool\Envelope;
use Jul6Art\DoctrineMcp\Tool\ToolException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs one command of the application per request. That is what keeps an answer true after a change in the code.
 */
final readonly class ConsoleRunner
{
    /**
     * @param non-empty-list<string> $console how to run the console, one argument per item: never a shell string
     */
    public function __construct(
        public string $directory,
        public array $console = [\PHP_BINARY, 'bin/console'],
        private int $timeout = 30,
    ) {
    }

    /**
     * "docker compose exec -T php bin/console", as typed in a terminal.
     *
     * @return non-empty-list<string>
     */
    public static function split(string $console): array
    {
        $arguments = array_values(array_filter(array_map(strval(...), str_getcsv(trim($console), ' ', '"', '')), static fn (string $argument): bool => '' !== $argument));

        return [] === $arguments ? throw new \InvalidArgumentException('The console command is empty.') : $arguments;
    }

    /**
     * @param array<array-key, mixed> $input
     */
    public function call(string $tool, array $input): Envelope
    {
        try {
            $process = $this->run('doctrine-mcp:call', $tool, '--input='.json_encode((object) $input, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
        } catch (ProcessTimedOutException) {
            return Envelope::failure($tool, new ToolException('timeout', \sprintf('The console gave no answer in %d seconds.', $this->timeout), 'Ask for less, or start the server with a longer --timeout.'));
        } catch (\Throwable $exception) {
            return Envelope::failure($tool, new ToolException('console_not_started', 'The console could not be started.', 'Check the --console option of the server.', ['message' => Redactor::clean($exception->getMessage())]));
        }

        foreach (self::objects($process) as $object) {
            $envelope = Envelope::fromArray($object);
            if ($envelope instanceof Envelope) {
                return $envelope;
            }
        }

        return Envelope::failure($tool, $this->explain($process));
    }

    /**
     * The tools of the project, null when the application does not start.
     *
     * @return list<string>|null
     */
    public function tools(): ?array
    {
        try {
            $process = $this->run('doctrine-mcp:about', '--json');
        } catch (\Throwable) {
            return null;
        }

        foreach (self::objects($process) as $about) {
            if (\is_array($about['tools'] ?? null)) {
                return array_values(array_filter($about['tools'], \is_string(...)));
            }
        }

        return null;
    }

    /**
     * The application may print something around the answer, a deprecation for example: the last object is the good one.
     *
     * @return iterable<array<array-key, mixed>>
     */
    private static function objects(Process $process): iterable
    {
        foreach (array_reverse(explode("\n", $process->getOutput())) as $line) {
            $value = str_starts_with($line, '{') ? json_decode($line, true) : null;
            if (\is_array($value)) {
                yield $value;
            }
        }
    }

    private function run(string ...$arguments): Process
    {
        $process = new Process([...$this->console, ...array_values($arguments), '--no-interaction', '--no-ansi'], $this->directory, timeout: $this->timeout);
        $process->run();

        return $process;
    }

    private function explain(Process $process): ToolException
    {
        $said = trim($process->getErrorOutput()) ?: trim($process->getOutput());
        $untrusted = ['exit_code' => $process->getExitCode(), 'message' => Redactor::clean($said)];

        if (1 === preg_match('/"doctrine-mcp(:\w+)?"/', $said)) {
            return new ToolException('bundle_not_enabled', 'The application does not know the doctrine-mcp commands.', 'Enable DoctrineMcpBundle in config/bundles.php for the environment of the console, usually dev.', $untrusted);
        }

        return new ToolException('app_boot_failed', 'The application does not start.', 'Fix the error in the message, often a syntax error or an invalid configuration, then call the tool again: this server does not need a restart.', $untrusted);
    }
}
