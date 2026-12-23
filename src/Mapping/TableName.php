<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

final readonly class TableName implements \Stringable
{
    public function __construct(
        public string $name,
        public ?string $schema = null,
        public bool $quoted = false,
    ) {
    }

    #[\Override]
    public function __toString(): string
    {
        return null === $this->schema ? $this->name : $this->schema.'.'.$this->name;
    }
}
