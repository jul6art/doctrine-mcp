<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\AST\DeleteStatement;
use Doctrine\ORM\Query\AST\SelectStatement;
use Doctrine\ORM\Query\AST\UpdateStatement;
use Doctrine\ORM\Query\TreeWalkerAdapter;

/**
 * Notes the entities of a query while Doctrine parses it: the parser does not give them.
 */
final class EntityCollector extends TreeWalkerAdapter
{
    public const string HINT = 'doctrine_mcp.entities';

    #[\Override]
    public function walkSelectStatement(SelectStatement $selectStatement): void
    {
        $this->collect(true);
    }

    #[\Override]
    public function walkUpdateStatement(UpdateStatement $updateStatement): void
    {
        $this->collect(false);
    }

    #[\Override]
    public function walkDeleteStatement(DeleteStatement $deleteStatement): void
    {
        $this->collect(false);
    }

    private function collect(bool $select): void
    {
        $found = $this->_getQuery()->getHint(self::HINT);
        \assert($found instanceof CollectedEntities);
        $found->select = $select;
        foreach ($this->getQueryComponents() as $alias => $component) {
            if (($component['metadata'] ?? null) instanceof ClassMetadata) {
                $found->classes[(string) $alias] = $component['metadata']->getName();
            }
        }
    }
}
