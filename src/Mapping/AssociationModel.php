<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

final readonly class AssociationModel implements \JsonSerializable
{
    /**
     * @param 'one_to_one'|'many_to_one'|'one_to_many'|'many_to_many'                                             $kind
     * @param class-string                                                                                        $target
     * @param list<array{column: string, references: string, nullable: bool, on_delete?: string, table?: string}> $joinColumns
     * @param list<string>                                                                                        $cascade
     */
    public function __construct(
        public string $property,
        public string $kind,
        public string $target,
        public bool $owning,
        public ?string $otherSide,
        public array $joinColumns = [],
        public ?string $joinTable = null,
        public array $cascade = [],
        public bool $orphanRemoval = false,
        public string $fetch = 'lazy',
        public bool $id = false,
        public ?string $declaredIn = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['property' => $this->property, 'kind' => $this->kind, 'target' => $this->target, 'owning_side' => $this->owning]
            + array_filter([
                'other_side' => $this->otherSide,
                'join_columns' => $this->joinColumns,
                'join_table' => $this->joinTable,
                'cascade' => $this->cascade,
                'orphan_removal' => $this->orphanRemoval,
                'fetch' => 'lazy' === $this->fetch ? null : $this->fetch,
                'id' => $this->id,
                'declared_in' => $this->declaredIn,
            ]);
    }
}
