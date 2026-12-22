<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;

final class ActiveFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return Customer::class === $targetEntity->getName() ? $targetTableAlias.'.active = true' : '';
    }
}
