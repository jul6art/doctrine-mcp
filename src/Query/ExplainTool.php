<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolException;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class ExplainTool implements ToolInterface
{
    public function __construct(
        private DqlTranslator $translator,
        private Managers $managers,
        private ManagerRegistry $registry,
        private ExplainConnection $connection,
        private int $timeout,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::EXPLAIN;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $dql = $input->text('dql');
        $sql = $input->text('sql');
        if ((null === $dql) === (null === $sql)) {
            throw new ToolException('invalid_input', 'Give either "dql" or "sql".', 'One of the two, not both.');
        }

        $values = $input->scalars('parameters');
        if (null !== $dql) {
            $query = $this->translator->translate($dql, $input->text('manager'));
            if (!$query->select || 1 !== \count($query->sql)) {
                throw new ToolException('not_a_select', 'Only one SELECT can be explained.', 'To see a write, explain the SELECT with the same WHERE.');
            }
            $sql = $query->sql[0];
            $values = $this->positioned($query, $values);
        } else {
            $sql = rtrim((string) $sql, "; \t\r\n");
            $values = $this->numbered($values);
        }
        SelectGuard::check($sql);

        $manager = $this->managers->get($this->managers->name($input->text('manager')));
        $own = array_search($manager->getConnection(), $this->registry->getConnections(), true);
        $connection = $this->connection->open(\is_string($own) ? $own : null);
        // Never ANALYZE: it runs the query.
        $explain = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'EXPLAIN (FORMAT JSON) ' : 'EXPLAIN FORMAT=JSON ';

        $plan = new ReadOnlySession($connection, $this->timeout)->run(
            static fn (Connection $session): mixed => $session->fetchOne($explain.$sql, $values, array_map(static fn (mixed $value): ParameterType => match (true) {
                \is_int($value) => ParameterType::INTEGER,
                \is_bool($value) => ParameterType::BOOLEAN,
                null === $value => ParameterType::NULL,
                default => ParameterType::STRING,
            }, $values)),
        );
        $decoded = \is_string($plan) ? json_decode($plan, true) : null;

        return new ToolResult(
            ['sql' => $sql],
            ['plan' => $decoded ?? $plan],
            ['The figures are estimates: the query was not executed. On a nearly empty database, the plan says little about production.'],
        );
    }

    /**
     * @param array<array-key, scalar|null> $values
     *
     * @return list<scalar|null>
     */
    private function positioned(TranslatedQuery $query, array $values): array
    {
        $missing = array_diff(array_map(strval(...), array_keys($query->parameters)), array_map(strval(...), array_keys($values)));
        if ([] !== $missing) {
            throw new ToolException('invalid_input', 'The query needs a value for: '.implode(', ', $missing).'.', 'Add them to "parameters", with a realistic value: the plan depends on it.');
        }

        $list = [];
        foreach ($query->parameters as $name => $positions) {
            foreach ($positions as $position) {
                $list[$position] = $values[$name];
            }
        }
        ksort($list);

        return array_values($list);
    }

    /**
     * @param array<array-key, scalar|null> $values
     *
     * @return array<string, scalar|null>|list<scalar|null>
     */
    private function numbered(array $values): array
    {
        $named = array_filter($values, \is_string(...), \ARRAY_FILTER_USE_KEY);
        if ($named === $values) {
            return $named;
        }
        ksort($values);

        return array_values($values);
    }
}
