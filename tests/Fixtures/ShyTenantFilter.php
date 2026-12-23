<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Without its value, it adds nothing and says nothing.
 */
final class ShyTenantFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return $this->hasParameter('tenant') ? $targetTableAlias.'.tenant_id = '.$this->getParameter('tenant') : '';
    }
}
