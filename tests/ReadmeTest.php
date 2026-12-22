<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests;

use Jul6Art\DoctrineMcp\DoctrineMcpBundle;
use Jul6Art\DoctrineMcp\Integration\Integration;
use Jul6Art\DoctrineMcp\Integration\IntegrationReport;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;

/**
 * composer.json, the README and the code promise the same things.
 */
final class ReadmeTest extends KernelCase
{
    public function testTheIntegrations(): void
    {
        $report = $this->boot()->getContainer()->get(IntegrationReport::class);
        self::assertInstanceOf(IntegrationReport::class, $report);
        self::assertSame(DoctrineMcpBundle::INTEGRATIONS, array_map(static fn (Integration $integration): string => $integration->name, $report->integrations));

        $composer = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['suggest']);
        self::assertIsArray($composer['require']);
        // Mate finds this package by itself: there is nothing for the container to decide.
        $bridges = [...array_map(static fn (Integration $integration): string => $integration->package, $report->integrations), 'symfony/ai-mate'];
        self::assertEqualsCanonicalizing($bridges, array_keys($composer['suggest']));

        foreach ($composer['suggest'] as $package => $adds) {
            self::assertStringContainsString(\sprintf('| `%s` | %s |', $package, $adds), self::readme());
        }
        self::assertSame([], array_filter(array_keys($composer['require']), static fn (int|string $package): bool => str_starts_with((string) $package, 'jul6art/')));
    }

    public function testTheTools(): void
    {
        preg_match_all('/^\| `([a-z_]+)` \| [A-Z]/m', self::readme(), $rows);

        self::assertSame(array_keys(ToolCatalog::all()), $rows[1]);
    }

    private static function readme(): string
    {
        return (string) file_get_contents(__DIR__.'/../README.md');
    }
}
