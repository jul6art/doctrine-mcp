<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

/**
 * Something the mapping alone does not say about an entity.
 */
final readonly class Mark implements \JsonSerializable
{
    /**
     * @param string      $name     short and stable: encrypted, soft_delete, audited
     * @param string|null $property the property it is about, null for the whole entity
     */
    public function __construct(
        public string $name,
        public string $meaning,
        public ?string $property = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['name' => $this->name]
            + (null === $this->property ? [] : ['property' => $this->property])
            + ['meaning' => $this->meaning];
    }
}
