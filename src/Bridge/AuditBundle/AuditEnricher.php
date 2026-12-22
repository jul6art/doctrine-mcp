<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\AuditBundle;

use Jul6Art\AuditBundle\Attribute\Auditable;
use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;

final class AuditEnricher implements EntityEnricherInterface
{
    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        $attribute = new \ReflectionClass($entity->class)->getAttributes(Auditable::class)[0] ?? null;
        if (null === $attribute) {
            return;
        }

        $audit = $attribute->newInstance();
        $on = array_keys(array_filter(['creations' => $audit->onCreate, 'updates' => $audit->onUpdate, 'deletions' => $audit->onDelete]));
        $ignored = $audit->ignoredFields ?? [];

        yield new Mark('audited', \sprintf(
            'An audit log records its %s%s. It is written by a Doctrine listener: a bulk DQL or SQL update leaves NO trace.',
            [] === $on ? 'events: none' : implode(', ', $on),
            [] === $ignored ? '' : ', except for '.implode(', ', $ignored),
        ));
    }
}
