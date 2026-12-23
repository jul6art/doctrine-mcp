<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;

/**
 * Its value comes from the request, as in many applications.
 */
final class TenantFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return Customer::class === $targetEntity->getName() ? $targetTableAlias.'.tenant_id = '.$this->getParameter('tenant') : '';
    }
}
