<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The SQL filters that add a condition to an entity. Asks the filters themselves, so it sees what Doctrine would send.
 */
final readonly class FilterReader
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * @param class-string $class
     *
     * @return list<array{name: string, class: string, condition: string}>
     */
    public function on(string $class, string $manager, string $alias = 'alias'): array
    {
        $entityManager = $this->registry->getManager($manager);
        if (!$entityManager instanceof EntityManagerInterface) {
            return [];
        }

        $metadata = $entityManager->getClassMetadata($class);
        if (!$metadata->isInheritanceTypeNone()) {
            // Doctrine asks the filters about the root of a hierarchy.
            $metadata = $entityManager->getClassMetadata($metadata->rootEntityName);
        }

        $filters = [];
        foreach ($entityManager->getFilters()->getEnabledFilters() as $name => $filter) {
            $condition = $this->condition($filter->addFilterConstraint(...), $metadata, $alias);
            if ('' !== $condition) {
                $filters[] = ['name' => (string) $name, 'class' => $filter::class, 'condition' => $condition];
            }
        }

        return $filters;
    }

    /**
     * @param \Closure(ClassMetadata<object>, string): string $constraint
     * @param ClassMetadata<object>                           $metadata
     */
    private function condition(\Closure $constraint, ClassMetadata $metadata, string $alias): string
    {
        try {
            return $constraint($metadata, $alias);
        } catch (\Throwable) {
            // Usually a parameter that the application only sets during a request.
            return 'unknown: the filter needs a parameter that is not set here';
        }
    }
}
