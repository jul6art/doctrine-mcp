<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class RelationGraphTool implements ToolInterface
{
    private const int MAX_ENTITIES = 40;

    public function __construct(
        private MappingReader $reader,
        private EntityFinder $finder,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::RELATION_GRAPH;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $start = $this->finder->get($input->requiredText('entity'));
        $depth = $input->count('depth', 1, 3);

        $relations = $this->relations($start->manager);
        $seen = [$start->class => true];
        $frontier = [$start->class];
        $truncated = false;
        for ($step = 0; $step < $depth; ++$step) {
            $next = [];
            foreach ($relations as $relation) {
                foreach ([[$relation['from'], $relation['to']], [$relation['to'], $relation['from']]] as [$here, $there]) {
                    if (!\in_array($here, $frontier, true) || isset($seen[$there])) {
                        continue;
                    }
                    if (\count($seen) >= self::MAX_ENTITIES) {
                        $truncated = true;
                        continue;
                    }
                    $seen[$there] = true;
                    $next[] = $there;
                }
            }
            $frontier = $next;
        }

        $relations = array_values(array_filter($relations, static fn (array $relation): bool => isset($seen[$relation['from']], $seen[$relation['to']])));

        return new ToolResult(
            ['entities' => array_keys($seen), 'relations' => $relations, 'mermaid' => $this->mermaid(array_keys($seen), $relations)],
            hints: $truncated ? [\sprintf('Stopped at %d entities: use a smaller depth.', self::MAX_ENTITIES)] : [],
            truncated: $truncated,
        );
    }

    /**
     * Each relation once, read from the side that owns the foreign key.
     *
     * @return list<array{from: string, to: string, property: string, kind: string, nullable: bool, other_side: string|null}>
     */
    private function relations(string $manager): array
    {
        $entities = [];
        foreach ($this->reader->all() as $entity) {
            if ($entity->manager === $manager) {
                $entities[$entity->class] = $entity;
            }
        }

        $relations = [];
        foreach ($entities as $class => $entity) {
            foreach ($entity->associations as $association) {
                // A relation inherited from another entity is already drawn on that one.
                $inherited = $association->declaredIn !== $class && isset($entities[$association->declaredIn ?? '']);
                if ($association->owning && !$inherited) {
                    $relations[] = [
                        'from' => $class,
                        'to' => $association->target,
                        'property' => $association->property,
                        'kind' => $association->kind,
                        'nullable' => $association->joinColumns[0]['nullable'] ?? true,
                        'other_side' => $association->otherSide,
                    ];
                }
            }
        }

        return $relations;
    }

    /**
     * @param list<string>                                                                                                   $classes
     * @param list<array{from: string, to: string, property: string, kind: string, nullable: bool, other_side: string|null}> $relations
     */
    private function mermaid(array $classes, array $relations): string
    {
        $names = [];
        foreach ($classes as $class) {
            $short = ltrim(strrchr($class, '\\') ?: $class, '\\');
            // Two entities may share a short name: the second one takes its full name.
            $names[$class] = \in_array($short, $names, true) ? str_replace('\\', '_', $class) : $short;
        }

        $lines = ['erDiagram'];
        foreach ($names as $name) {
            $lines[] = '    '.$name;
        }
        foreach ($relations as $relation) {
            $one = $relation['nullable'] ? 'o|' : '||';
            $lines[] = \sprintf('    %s %s %s : "%s"', $names[$relation['from']], match ($relation['kind']) {
                'many_to_many' => '}o--o{',
                'one_to_one' => '|o--'.$one,
                default => '}o--'.$one,
            }, $names[$relation['to']], $relation['property']);
        }

        return implode("\n", $lines);
    }
}
