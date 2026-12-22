<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\PushBundle;

use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;
use Jul6Art\PushBundle\Attribute\Asyncable;
use Jul6Art\PushBundle\Attribute\BroadcastableEntity;

final class PushEnricher implements EntityEnricherInterface
{
    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        $class = new \ReflectionClass($entity->class);

        foreach ($class->getAttributes(BroadcastableEntity::class) as $attribute) {
            $fields = $attribute->newInstance()->changedFields;
            yield new Mark('broadcast', 'Its changes are pushed to the browsers in real time, by a Doctrine listener: a bulk update sends nothing.'.([] === $fields ? '' : ' Watched fields: '.implode(', ', $fields).'.'));
        }

        foreach ($class->getAttributes(Asyncable::class) as $attribute) {
            $async = $attribute->newInstance();
            yield new Mark('async_events', \sprintf('Dispatches %s on %s.', $async->getEventClass(), implode(', ', $async->getEvents()) ?: 'each lifecycle event'));
        }
    }
}
