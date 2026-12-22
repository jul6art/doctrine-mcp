<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

/**
 * Adds what a project or a bundle knows about its entities. Implement it: autoconfiguration does the rest.
 */
interface EntityEnricherInterface
{
    /**
     * @return iterable<Mark>
     */
    public function enrich(EntityModel $entity): iterable;
}
