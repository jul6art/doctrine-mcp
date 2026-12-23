<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Mcp;

use Jul6Art\DoctrineMcp\Tests\TestProject;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Speaks to the real server, over its real standard input and output.
 */
final class ServerTest extends TestCase
{
    private TestProject $project;
    private ?Process $server = null;
    private InputStream $input;
    private int $id = 0;

    #[\Override]
    protected function setUp(): void
    {
        $this->project = new TestProject();
    }

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->server instanceof Process) {
            $this->input->close();
            $this->server->stop();
        }
        $this->project->remove();
    }

    public function testHandshakeAndTools(): void
    {
        $hello = $this->open();
        self::assertSame('doctrine-mcp', $hello['serverInfo']['name']);
        self::assertStringContainsString('describe_entity', $hello['instructions']);

        $tools = $this->ask('tools/list', new \stdClass())['tools'];
        self::assertSame(ToolCatalog::BASE, array_column($tools, 'name'));
        self::assertIsArray($tools);
        foreach ($tools as $tool) {
            self::assertTrue($tool['annotations']['readOnlyHint']);
            self::assertSame('object', $tool['inputSchema']['type']);
            self::assertStringContainsString('Call it', $tool['description']);
        }
    }

    public function testAChangeInTheCodeIsSeenWithoutARestart(): void
    {
        $this->open();
        self::assertStringNotContainsString('titre', $this->describeBook()['text']);

        $this->project->entity("#[ORM\\Column(name: 'titre')] public string \$title = '';");
        $after = $this->describeBook();
        self::assertFalse($after['isError']);
        self::assertStringContainsString('"property":"title","column":"titre"', $after['text']);
    }

    /**
     * Doctrine never looks at the date of the files behind its cache.
     */
    public function testAChangeIsSeenBehindACacheThatOutlivesTheProcess(): void
    {
        $this->project->remove();
        $pool = "['type' => 'pool', 'pool' => 'cache.app']";
        $this->project = new TestProject(orm: "['metadata_cache_driver' => {$pool}, 'query_cache_driver' => {$pool}]");
        $this->project->entity("#[ORM\\Column(name: 'titre')] public string \$title = '';");
        // The application fills its cache, as a request does.
        new Process([\PHP_BINARY, 'bin/console', 'doctrine:mapping:info'], $this->project->directory)->mustRun();

        $this->open();
        self::assertStringContainsString('"column":"titre"', $this->describeBook()['text']);
        self::assertStringContainsString('titre', $this->titleQuery());
        $this->project->entity("#[ORM\\Column(name: 'intitule')] public string \$title = '';");

        self::assertStringContainsString('"column":"intitule"', $this->describeBook()['text']);
        self::assertStringContainsString('intitule', $this->titleQuery());
    }

    public function testABrokenApplicationIsReportedAndTheServerLivesOn(): void
    {
        $kernel = (string) file_get_contents($this->project->directory.'/src/Kernel.php');
        $this->open();

        $this->project->entity('public function (');
        $broken = $this->describeBook();
        self::assertTrue($broken['isError']);
        self::assertStringContainsString('"code":"invalid_code"', $broken['text']);
        self::assertStringContainsString('Book.php', $broken['text']);

        $this->project->entity();
        $this->project->write('src/Kernel.php', '<?php nope(');
        $broken = $this->describeBook();
        self::assertTrue($broken['isError']);
        self::assertStringContainsString('"code":"app_boot_failed"', $broken['text']);
        self::assertStringContainsString('Kernel.php', $broken['text']);

        $this->project->write('src/Kernel.php', $kernel);
        self::assertFalse($this->describeBook()['isError']);
    }

    public function testAnApplicationBrokenAtTheStartStillOffersTheTools(): void
    {
        $this->project->write('src/Kernel.php', '<?php nope(');
        $this->open();

        self::assertSame(array_keys(ToolCatalog::all()), array_column($this->ask('tools/list', new \stdClass())['tools'], 'name'));
    }

    private function titleQuery(): string
    {
        $text = $this->ask('tools/call', ['name' => 'dql_to_sql', 'arguments' => ['dql' => 'SELECT b.title FROM App\Entity\Book b']])['content'][0]['text'];
        self::assertIsString($text);

        return $text;
    }

    /**
     * @return array{text: string, isError: bool}
     */
    private function describeBook(): array
    {
        $result = $this->ask('tools/call', ['name' => 'describe_entity', 'arguments' => ['entity' => 'Book']]);

        $text = $result['content'][0]['text'];
        self::assertIsString($text);

        return ['text' => $text, 'isError' => true === ($result['isError'] ?? null)];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function open(): array
    {
        // The root package is this repository: "bin/console" has to be given in full.
        $console = \sprintf('"%s" "%s/bin/console"', \PHP_BINARY, $this->project->directory);
        $this->input = new InputStream();
        $this->server = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/bin/doctrine-mcp', 'serve', '--console='.$console], $this->project->directory, input: $this->input, timeout: 60);
        $this->server->start();

        $hello = $this->ask('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]);
        $this->input->write(json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], \JSON_THROW_ON_ERROR)."\n");

        return $hello;
    }

    /**
     * @param array<string, mixed>|\stdClass $params
     *
     * @return array<array-key, mixed>
     */
    private function ask(string $method, array|\stdClass $params): array
    {
        self::assertInstanceOf(Process::class, $this->server);
        $id = ++$this->id;
        $this->input->write(json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], \JSON_THROW_ON_ERROR)."\n");

        $answer = null;
        $received = '';
        // It returns too when the server stops: the assertion below then shows why.
        $this->server->waitUntil(static function (string $type, string $output) use ($id, &$answer, &$received): bool {
            if (Process::OUT !== $type) {
                return false;
            }
            $received .= $output;
            foreach (explode("\n", $received) as $line) {
                $message = json_decode($line, true);
                if (\is_array($message) && ($message['id'] ?? null) === $id) {
                    $answer = $message;

                    return true;
                }
            }

            return false;
        });
        self::assertIsArray($answer, $this->server->getErrorOutput());
        self::assertArrayHasKey('result', $answer, json_encode($answer, \JSON_THROW_ON_ERROR));

        self::assertIsArray($answer['result']);

        return $answer['result'];
    }
}
