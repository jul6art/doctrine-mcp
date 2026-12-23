<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\QueryException;
use Jul6Art\DoctrineMcp\Mapping\FilterReader;
use Jul6Art\DoctrineMcp\Tool\ToolException;

final readonly class DqlTranslator
{
    public function __construct(
        private Managers $managers,
        private FilterReader $filters,
    ) {
    }

    public function translate(string $dql, ?string $manager): TranslatedQuery
    {
        $name = $this->managers->name($manager);
        $query = $this->managers->get($name)->createQuery($dql);
        // The SQL cached before the mapping changed would come back.
        $query->useQueryCache(false);
        $found = new CollectedEntities();
        $walkers = $query->getHint(Query::HINT_CUSTOM_TREE_WALKERS);
        $query->setHint(EntityCollector::HINT, $found);
        $query->setHint(Query::HINT_CUSTOM_TREE_WALKERS, [...(\is_array($walkers) ? $walkers : []), EntityCollector::class]);

        try {
            $mappings = new Parser($query)->parse()->getParameterMappings();
            $sql = $query->getSQL();
        } catch (QueryException $exception) {
            throw $this->invalid($dql, $exception);
        }

        $entities = [];
        foreach ($found->classes as $alias => $class) {
            $entities[] = ['entity' => $class, 'alias' => $alias, 'filters' => $this->filters->on($class, $name, $alias)];
        }

        return new TranslatedQuery(\is_array($sql) ? array_values($sql) : [$sql], array_map(array_values(...), $mappings), $entities, $found->select);
    }

    private function invalid(string $dql, QueryException $exception): ToolException
    {
        $untrusted = ['message' => $exception->getMessage()];
        if (1 === preg_match('/line (\d+), col (\d+)/', $exception->getMessage(), $at) && '0' === $at[1]) {
            $column = (int) $at[2];
            $untrusted += ['column' => $column, 'near' => mb_substr($dql, max(0, $column - 20), 40)];
        }

        return new ToolException('invalid_dql', 'Doctrine cannot parse this DQL.', 'Read the message. DQL uses class and property names, not tables and columns: describe_entity gives them.', $untrusted, $exception);
    }
}
