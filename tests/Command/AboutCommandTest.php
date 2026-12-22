<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Command;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;

final class AboutCommandTest extends KernelCase
{
    public function testForAHuman(): void
    {
        $tester = $this->console($this->boot(), 'doctrine-mcp:about');
        $display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('describe_entity', $display);
        self::assertStringNotContainsString('* pending_migrations', $display);
        self::assertStringContainsString('doctrine/doctrine-migrations-bundle not_registered', $display);
        self::assertStringContainsString('To turn it on: doctrine_mcp.explain.enabled: true', $display);
    }

    public function testForAProgram(): void
    {
        $tester = $this->console($this->boot(new TestKernel(extraBundles: [DoctrineMigrationsBundle::class])), 'doctrine-mcp:about', ['--json' => true]);
        $about = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($about);
        self::assertContains('pending_migrations', $about['tools']);
        self::assertNotContains('explain', $about['tools']);
        self::assertSame(['api_platform', 'audit', 'core', 'devtools', 'migrations', 'push'], array_column($about['integrations'], 'name'));
    }

    public function testExplainWithADatabaseThatDoesNotAnswer(): void
    {
        $tester = $this->console($this->boot(new TestKernel(['explain' => true])), 'doctrine-mcp:about');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('its database does not answer', $tester->getDisplay());
    }

    public function testCallRefusesAnInputThatIsNotJson(): void
    {
        $tester = $this->console($this->boot(), 'doctrine-mcp:call', ['tool' => 'list_entities', '--input' => '{oops']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('"code":"invalid_input"', $tester->getDisplay());
    }
}
