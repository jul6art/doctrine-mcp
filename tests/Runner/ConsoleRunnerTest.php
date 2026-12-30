<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Runner;

use Jul6Art\DoctrineMcp\Bridge\Mate\DoctrineTools;
use Jul6Art\DoctrineMcp\DoctrineMcpBundle;
use Jul6Art\DoctrineMcp\Runner\ConsoleRunner;
use Jul6Art\DoctrineMcp\Tests\TestProject;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ConsoleRunnerTest extends TestCase
{
    private TestProject $project;

    #[\Override]
    protected function setUp(): void
    {
        $this->project = new TestProject();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->project->remove();
    }

    public function testMateAndTheConsoleGiveTheSameAnswer(): void
    {
        $runner = new ConsoleRunner($this->project->directory);
        $answer = json_decode($runner->call('describe_entity', ['entity' => 'Book'])->toJson(), true);

        self::assertIsArray($answer);
        self::assertTrue($answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertSame($answer, json_decode(new DoctrineTools($runner)->describeEntity('Book'), true));

        $console = new Process([\PHP_BINARY, '-d', 'display_errors=stderr', 'bin/console', 'doctrine-mcp:call', 'describe_entity', '--input={"entity": "Book"}', '--pretty'], $this->project->directory);
        self::assertSame($answer, json_decode($console->mustRun()->getOutput(), true));
    }

    public function testWhatTheApplicationPrintsIsSkipped(): void
    {
        $runner = new ConsoleRunner($this->project->directory);
        $answer = $runner->call('describe_entity', ['entity' => 'Book'])->toJson();
        $kernel = (string) file_get_contents($this->project->directory.'/src/Kernel.php');
        $this->project->write('src/Kernel.php', str_replace('namespace App;', "namespace App;\necho \"\\nDeprecated: old {\\n{}\\n\"; register_shutdown_function(static function (): void { echo \"\\n{\\\"tool\\\": 1}\\nbye\"; });", $kernel));

        self::assertSame($answer, $runner->call('describe_entity', ['entity' => 'Book'])->toJson());
        self::assertSame(ToolCatalog::BASE, $runner->tools());
    }

    public function testAnArgumentIsNeverReadByAShell(): void
    {
        $name = '"; touch pwned; $(touch pwned) `touch pwned` \' %PATH% é';
        $answer = new ConsoleRunner($this->project->directory)->call('describe_entity', ['entity' => $name]);

        self::assertStringContainsString(str_replace('/', '\\', $name), (string) ($answer->error['message'] ?? ''));
        self::assertFileDoesNotExist($this->project->directory.'/pwned');
    }

    public function testTheTimeout(): void
    {
        $this->project->write('slow.php', '<?php sleep(20);');

        self::assertSame('timeout', new ConsoleRunner($this->project->directory, [\PHP_BINARY, 'slow.php'], 1)->call('list_entities', [])->error['code'] ?? null);
    }

    public function testTheBundleIsNotEnabled(): void
    {
        $kernel = (string) file_get_contents($this->project->directory.'/src/Kernel.php');
        $this->project->write('src/Kernel.php', str_replace('yield new \\'.DoctrineMcpBundle::class.'();', '', $kernel));

        self::assertSame('bundle_not_enabled', new ConsoleRunner($this->project->directory)->call('list_entities', [])->error['code'] ?? null);
    }

    public function testTheConsoleIsSplitIntoArguments(): void
    {
        self::assertSame(['docker', 'compose', 'exec', '-T', 'php', 'bin/console'], ConsoleRunner::split('docker compose  exec -T php bin/console'));
        self::assertSame(['/opt/my php/php', 'bin/console'], ConsoleRunner::split('"/opt/my php/php" bin/console'));

        $this->expectException(\InvalidArgumentException::class);
        ConsoleRunner::split('  ');
    }
}
