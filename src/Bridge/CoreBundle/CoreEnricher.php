<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\CoreBundle;

use Jul6Art\CoreBundle\Attribute\Purgeable;
use Jul6Art\CoreBundle\Doctrine\SoftDeleteFilter;
use Jul6Art\CoreBundle\Doctrine\Type\EncryptedStringType;
use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\FieldModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;

final class CoreEnricher implements EntityEnricherInterface
{
    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        foreach ($entity->fields as $field) {
            if (null !== $field->typeClass && is_a($field->typeClass, EncryptedStringType::class, true)) {
                yield new Mark('encrypted', 'Encrypted in the database. A WHERE, a LIKE or an ORDER BY on it compares ciphertext, and raw SQL reads it unreadable.', $field->property);
            }
        }

        if ($entity->field(SoftDeleteFilter::FIELD) instanceof FieldModel && [] !== array_filter($entity->filters, static fn (array $filter): bool => is_a($filter['class'], SoftDeleteFilter::class, true))) {
            yield new Mark('soft_delete', 'Deleted rows stay in the table and the ORM hides them. Raw SQL sees them.', SoftDeleteFilter::FIELD);
        }

        foreach (new \ReflectionClass($entity->class)->getAttributes(Purgeable::class) as $attribute) {
            $purge = $attribute->newInstance();
            yield new Mark('purgeable', \sprintf('Rows are deleted for good when "%s" is older than "%s"%s.', $purge->field, $purge->interval, '' === $purge->condition ? '' : \sprintf(' and "%s" is true', $purge->condition)), $purge->field);
        }
    }
}
