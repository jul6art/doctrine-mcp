<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;

/**
 * Several tenants at once, for someone who works for more than one.
 */
final class TenantsFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return Customer::class === $targetEntity->getName() ? $targetTableAlias.'.tenant_id IN ('.$this->getParameterList('tenants').')' : '';
    }
}
