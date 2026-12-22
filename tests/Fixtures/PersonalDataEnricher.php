<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Tag;

final class PersonalDataEnricher implements EntityEnricherInterface
{
    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        if (Customer::class === $entity->class) {
            yield new Mark('personal_data', 'Never log it.', 'email');
        }
        if (Tag::class === $entity->class) {
            throw new \LogicException('broken, password=s3cret');
        }
    }
}
