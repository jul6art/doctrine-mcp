<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Jul6Art\DoctrineMcp\Tool\ToolException;

final readonly class EntityFinder
{
    public function __construct(private MappingReader $reader)
    {
    }

    /**
     * Accepts a full class name, or a short name when only one entity has it.
     *
     * @throws ToolException
     */
    public function get(string $name): EntityModel
    {
        $name = ltrim(str_replace('/', '\\', $name), '\\');
        $entities = $this->reader->all();

        $matches = array_values(array_filter($entities, static fn (EntityModel $entity): bool => 0 === strcasecmp($entity->class, $name)));
        if ([] === $matches) {
            $matches = array_values(array_filter($entities, static fn (EntityModel $entity): bool => 0 === strcasecmp($entity->shortName(), $name)));
        }
        if (1 === \count($matches)) {
            return $matches[0];
        }
        if (1 < \count($matches)) {
            $candidates = array_values(array_unique(array_map(static fn (EntityModel $entity): string => $entity->class, $matches)));
            if (1 === \count($candidates)) {
                // The same class, mapped by several entity managers.
                return $matches[0];
            }

            throw new ToolException('ambiguous_entity', \sprintf('Several entities are named "%s": %s.', $name, implode(', ', $candidates)), 'Call the tool again with the full class name.');
        }

        throw new ToolException('unknown_entity', \sprintf('No entity is named "%s".', $name), $this->suggestion($name, $entities));
    }

    /**
     * @param list<EntityModel> $entities
     */
    private function suggestion(string $name, array $entities): string
    {
        $distances = [];
        foreach ($entities as $entity) {
            $distance = levenshtein(strtolower($name), strtolower($entity->shortName()));
            if ($distance <= 3 || str_contains(strtolower($entity->shortName()), strtolower($name))) {
                $distances[$entity->class] = $distance;
            }
        }
        asort($distances);

        return [] === $distances
            ? 'Call list_entities to see them.'
            : 'Close names: '.implode(', ', \array_slice(array_keys($distances), 0, 5)).'.';
    }
}
