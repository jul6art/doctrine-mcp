<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

final readonly class FieldModel implements \JsonSerializable
{
    /**
     * @param class-string|null $typeClass the Doctrine type, for the enrichers
     * @param list<int|string>  $enumCases
     */
    public function __construct(
        public string $property,
        public string $column,
        public string $type,
        public ?string $typeClass,
        public bool $nullable,
        public bool $id = false,
        public bool $unique = false,
        public ?int $length = null,
        public ?int $precision = null,
        public ?int $scale = null,
        public ?string $enum = null,
        public array $enumCases = [],
        public int|string|bool|float|null $default = null,
        public bool $version = false,
        public bool $insertable = true,
        public bool $updatable = true,
        public ?string $declaredIn = null,
    ) {
    }

    /**
     * Only what says something: an agent pays for each word.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['property' => $this->property, 'column' => $this->column, 'type' => $this->type, 'nullable' => $this->nullable]
            + array_filter([
                'id' => $this->id,
                'unique' => $this->unique,
                'length' => $this->length,
                'precision' => $this->precision,
                'scale' => $this->scale,
                'enum' => $this->enum,
                'enum_cases' => $this->enumCases,
                'version' => $this->version,
                'read_only_on_insert' => !$this->insertable,
                'read_only_on_update' => !$this->updatable,
                'declared_in' => $this->declaredIn,
            ])
            + (null === $this->default ? [] : ['database_default' => $this->default]);
    }
}
