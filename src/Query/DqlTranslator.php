<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\QueryException;
use Jul6Art\DoctrineMcp\Mapping\FilterReader;
use Jul6Art\DoctrineMcp\Mapping\FilterValues;
use Jul6Art\DoctrineMcp\Security\Redactor;
use Jul6Art\DoctrineMcp\Tool\ToolException;

final readonly class DqlTranslator
{
    public function __construct(
        private Managers $managers,
        private FilterReader $filters,
        private FilterValues $values,
    ) {
    }

    public function translate(string $dql, ?string $manager): TranslatedQuery
    {
        $name = $this->managers->name($manager);
        $query = $this->values->applyTo($this->managers->get($name))->createQuery($dql);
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
        } catch (ConnectionException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // A filter without its value stops Doctrine with an error of its own.
            $this->refuseUnresolved($this->entities($found, $name), $exception);

            throw $exception;
        }

        $entities = $this->entities($found, $name);
        $this->refuseUnresolved($entities);

        return new TranslatedQuery(\is_array($sql) ? array_values($sql) : [$sql], array_map(array_values(...), $mappings), $entities, $found->select, $this->filters->notApplied($entities, $name));
    }

    /**
     * @return list<array{entity: class-string, alias: string, filters: list<array{name: string, class: string, condition: string, resolved?: false, missing_parameter?: string, enabled_by?: string}>}>
     */
    private function entities(CollectedEntities $found, string $manager): array
    {
        $entities = [];
        foreach ($found->classes as $alias => $class) {
            $entities[] = ['entity' => $class, 'alias' => $alias, 'filters' => $this->filters->on($class, $manager, $alias)];
        }

        return $entities;
    }

    /**
     * The SQL without the condition would look right and return rows that the application hides.
     *
     * @param list<array{entity: class-string, alias: string, filters: list<array{name: string, class: string, condition: string, resolved?: false, missing_parameter?: string, enabled_by?: string}>}> $entities
     */
    private function refuseUnresolved(array $entities, ?\Throwable $previous = null): void
    {
        $names = [];
        foreach ($entities as $entity) {
            foreach ($entity['filters'] as $filter) {
                if (isset($filter['resolved'])) {
                    $names[] = \sprintf('%s on %s as "%s"', FilterReader::label($filter['name'], $filter['class'], $filter['missing_parameter'] ?? null), $entity['entity'], $entity['alias']);
                }
            }
        }
        if ([] === $names) {
            return;
        }

        throw new ToolException('unresolved_filter', 'A SQL filter is enabled, but its condition is unknown here: '.implode(', ', $names).'.', 'No SQL is given: without this condition, it would return rows that the application hides. The value is usually set during a request; the developer can give one to doctrine-mcp, in doctrine_mcp.filters. Do not run this query without adding the condition yourself.', $previous instanceof \Throwable ? ['message' => Redactor::clean($previous->getMessage())] : [], $previous);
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
