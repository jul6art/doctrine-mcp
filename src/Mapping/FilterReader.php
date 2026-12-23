<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The SQL filters that add a condition to an entity. Asks the filters themselves, so it sees what Doctrine would send.
 */
final readonly class FilterReader
{
    /**
     * @param array<string, array<string, class-string<SQLFilter>>> $configured by entity manager, then by name
     */
    public function __construct(
        private ManagerRegistry $registry,
        private array $configured = [],
        private FilterValues $values = new FilterValues(),
    ) {
    }

    /**
     * @param class-string $class
     *
     * @return list<array{name: string, class: string, condition: string, resolved?: false, missing_parameter?: string, enabled_by?: string}> "resolved" is there when the condition is unknown, "enabled_by" when it is not the application that enables it
     */
    public function on(string $class, string $manager, string $alias = 'alias'): array
    {
        $entityManager = $this->registry->getManager($manager);
        if (!$entityManager instanceof EntityManagerInterface) {
            return [];
        }
        $this->values->applyTo($entityManager);

        $filters = [];
        foreach ($entityManager->getFilters()->getEnabledFilters() as $name => $filter) {
            $condition = $this->condition($filter, $entityManager, $class, $alias);
            if ('' !== $condition['condition']) {
                $filters[] = ['name' => (string) $name, 'class' => $filter::class] + $condition + ($this->values->has((string) $name) ? ['enabled_by' => FilterValues::PARAMETER] : []);
            }
        }

        return $filters;
    }

    /**
     * The filters that leave no trace in the SQL: those that are not enabled here, and those that add nothing to these
     * entities. The second ones may not concern them, or may be waiting for a value without saying so.
     *
     * @param list<array{entity: class-string, alias: string}> $entities
     *
     * @return list<array{name: string, class: string, enabled: bool, would_add?: list<array{alias: string, condition: string, resolved?: false, missing_parameter?: string}>}>
     */
    public function notApplied(array $entities, string $manager): array
    {
        $entityManager = $this->registry->getManager($manager);
        if (!$entityManager instanceof EntityManagerInterface) {
            return [];
        }
        $this->values->applyTo($entityManager);

        $enabled = $entityManager->getFilters()->getEnabledFilters();
        $filters = [];
        foreach (array_map(static fn (SQLFilter $filter): string => $filter::class, $enabled) + ($this->configured[$manager] ?? []) as $name => $class) {
            // One of our own when it is not enabled: enabling it, even for a moment, would change the entity manager.
            $filter = $enabled[$name] ?? new $class($entityManager);
            $adds = [];
            foreach ($entities as ['entity' => $entity, 'alias' => $alias]) {
                $condition = $this->condition($filter, $entityManager, $entity, $alias);
                if ('' !== $condition['condition']) {
                    $adds[] = ['alias' => $alias] + $condition;
                }
            }
            $isEnabled = isset($enabled[$name]);
            if (!$isEnabled || [] === $adds) {
                $filters[] = ['name' => (string) $name, 'class' => $class, 'enabled' => $isEnabled] + ([] === $adds ? [] : ['would_add' => $adds]);
            }
        }

        return $filters;
    }

    /**
     * A filter as every message writes it. The class is where to look: a filter is declared in the configuration of
     * Doctrine, and nothing in the mapping leads to it.
     */
    public static function label(string $name, string $class, ?string $missingParameter = null): string
    {
        return \sprintf('%s (%s%s)', $name, $class, null === $missingParameter ? '' : \sprintf(', parameter "%s" not set', $missingParameter));
    }

    /**
     * @param class-string $class
     *
     * @return array{condition: string, resolved?: false, missing_parameter?: string}
     */
    private function condition(SQLFilter $filter, EntityManagerInterface $manager, string $class, string $alias): array
    {
        $metadata = $manager->getClassMetadata($class);
        if (!$metadata->isInheritanceTypeNone()) {
            // Doctrine asks the filters about the root of a hierarchy.
            $metadata = $manager->getClassMetadata($metadata->rootEntityName);
        }

        try {
            return ['condition' => $filter->addFilterConstraint($metadata, $alias)];
        } catch (ConnectionException) {
            // Quoting the value of a parameter opens the connection.
            return ['condition' => 'unknown: the filter needs the database, which does not answer', 'resolved' => false];
        } catch (\Throwable $exception) {
            // Usually a parameter that the application only sets during a request. Only the message of Doctrine names it.
            if (1 === preg_match("/^Parameter '(.+)' does not exist\\.$/", $exception->getMessage(), $match)) {
                return ['condition' => \sprintf('unknown: the filter needs its parameter "%s", which is not set here', $match[1]), 'resolved' => false, 'missing_parameter' => $match[1]];
            }

            return ['condition' => 'unknown: the filter fails here, usually because it waits for a value that is only set during a request', 'resolved' => false];
        }
    }
}
