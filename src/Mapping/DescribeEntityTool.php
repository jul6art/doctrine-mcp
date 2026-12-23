<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Jul6Art\DoctrineMcp\Schema\DatabaseWriters;
use Jul6Art\DoctrineMcp\Security\Redactor;
use Jul6Art\DoctrineMcp\Tool\ToolCatalog;
use Jul6Art\DoctrineMcp\Tool\ToolInput;
use Jul6Art\DoctrineMcp\Tool\ToolInterface;
use Jul6Art\DoctrineMcp\Tool\ToolResult;

final readonly class DescribeEntityTool implements ToolInterface
{
    public function __construct(
        private EntityFinder $finder,
        private FilterReader $filters,
        /** @var iterable<EntityEnricherInterface> */
        private iterable $enrichers,
        /** @var list<array{event: string, class: string}> */
        private array $eventListeners,
        private DatabaseWriters $database,
    ) {
    }

    #[\Override]
    public static function name(): string
    {
        return ToolCatalog::DESCRIBE_ENTITY;
    }

    #[\Override]
    public function call(ToolInput $input): ToolResult
    {
        $entity = $this->finder->get($input->requiredText('entity'));

        $hints = ['Callbacks and listeners are the declared ones, foreign key actions and triggers those of the connected database. A bulk DQL or SQL update, a form, an API, a stored procedure or another application can write a field and is not listed here: search the code before saying that nothing does.'];
        $database = $this->database->of($entity);
        $marks = [];
        $untrusted = $database['untrusted'];
        try {
            foreach ($this->enrichers as $enricher) {
                foreach ($enricher->enrich($entity) as $mark) {
                    $marks[] = $mark;
                }
            }
        } catch (\Throwable $exception) {
            // The mapping does not depend on the package of a bridge. Around the loop: creating an enricher may fail too.
            $untrusted['marks_error'] = Redactor::clean($exception->getMessage());
            $hints[] = 'The marks are incomplete: an integration failed, see marks_error. bin/console doctrine-mcp:about lists them, and doctrine_mcp.integrations turns one off.';
        }

        return new ToolResult(
            ['entity' => $entity->class, 'table' => $entity->table, 'manager' => $entity->manager]
            + array_filter([
                'repository' => $entity->repository,
                'read_only' => $entity->readOnly,
                'inheritance' => $entity->inheritance,
            ])
            + ['fields' => $entity->fields, 'relations' => $entity->associations]
            + array_filter([
                'indexes' => $entity->indexes,
                'callbacks' => $entity->callbacks,
                'entity_listeners' => $entity->listeners,
                'listeners_of_every_entity' => $this->eventListeners,
                'sql_filters' => $this->filters->on($entity->class, $entity->manager),
                'filters_not_applied' => $this->filters->notApplied([['entity' => $entity->class, 'alias' => 'alias']], $entity->manager),
                'marks' => $marks,
            ])
            + ['database' => $database['data']],
            $untrusted,
            [...$hints, ...$database['hints']],
        );
    }
}
