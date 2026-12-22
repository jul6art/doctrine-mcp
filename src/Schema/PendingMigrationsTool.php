<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Schema;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\ExecutedMigration;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class PendingMigrationsTool implements ToolInterface
{
    private const int LIMIT = 100;

    public function __construct(
        private DependencyFactory $migrations,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::PENDING_MIGRATIONS;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $calculator = $this->migrations->getMigrationStatusCalculator();

        $pending = array_map(static fn (AvailableMigration $migration): array => array_filter([
            'version' => (string) $migration->getVersion(),
            'description' => $migration->getMigration()->getDescription(),
        ]), array_values($calculator->getNewMigrations()->getItems()));
        $missing = array_map(static fn (ExecutedMigration $migration): string => (string) $migration->getVersion(), array_values($calculator->getExecutedUnavailableMigrations()->getItems()));

        $hints = [];
        if ([] !== $pending) {
            $hints[] = 'The database is behind the code: a missing column or table may simply wait in one of these.';
        }
        if ([] !== $missing) {
            $hints[] = 'Some executed migrations are not in the code: they often come from another branch.';
        }

        return new ToolResult(
            ['pending_total' => \count($pending), 'pending' => \array_slice($pending, 0, self::LIMIT), 'executed_but_missing' => \array_slice($missing, 0, self::LIMIT)],
            hints: $hints,
            truncated: max(\count($pending), \count($missing)) > self::LIMIT,
        );
    }
}
