<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Mcp;

use Jul6Art\DoctrineMcp\Mcp\InstallCommand;
use Jul6Art\DoctrineMcp\Tests\TestProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class InstallCommandTest extends TestCase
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

    public function testANewFile(): void
    {
        self::assertSame(0, $this->install(['--console' => 'docker compose exec -T php bin/console']));
        self::assertSame(['mcpServers' => ['doctrine' => ['command' => 'vendor/bin/doctrine-mcp', 'args' => ['serve', '--console=docker compose exec -T php bin/console']]]], json_decode($this->file(), true));
    }

    public function testTheOtherServersAreKept(): void
    {
        $this->project->write('.mcp.json', '{"mcpServers": {"other": {"command": "x", "env": {}}}, "note": "é/è"}');

        self::assertSame(0, $this->install());
        self::assertStringContainsString('"env": {}', $this->file());
        self::assertStringContainsString('"note": "é/è"', $this->file());
        self::assertStringContainsString('"doctrine"', $this->file());

        // Twice is the same as once.
        $once = $this->file();
        self::assertSame(0, $this->install());
        self::assertSame($once, $this->file());
    }

    public function testAnExistingServerIsNotReplacedInSilence(): void
    {
        $this->project->write('.mcp.json', $mine = '{"mcpServers": {"doctrine": {"command": "mine"}}}');

        self::assertSame(1, $this->install());
        self::assertSame($mine, $this->file());
        self::assertSame(0, $this->install(['--force' => true]));
        self::assertStringNotContainsString('mine', $this->file());
    }

    public function testAnInvalidFileIsLeftAlone(): void
    {
        $this->project->write('.mcp.json', '{oops');

        self::assertSame(1, $this->install());
        self::assertSame('{oops', $this->file());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function install(array $options = []): int
    {
        return new CommandTester(new InstallCommand($this->project->directory))->execute($options);
    }

    private function file(): string
    {
        return (string) file_get_contents($this->project->directory.'/.mcp.json');
    }
}
