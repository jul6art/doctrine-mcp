<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Schema;

use Jul6Art\DoctrineMcp\Mapping\TableName;

/**
 * A trigger of the database. Its body stays here: it may hold anything, a value or a password included.
 */
final readonly class Trigger implements \JsonSerializable
{
    /**
     * @param list<string> $events  insert, update, delete or truncate
     * @param bool         $visible whether its table is found without naming the schema
     */
    public function __construct(
        public string $name,
        public string $table,
        public ?string $schema,
        public string $timing,
        public array $events,
        public string $body,
        public bool $visible = true,
        public bool $enabled = true,
    ) {
    }

    public function isOn(TableName $table): bool
    {
        return 0 === strcasecmp($table->name, $this->table)
            && (null === $table->schema ? $this->visible : null === $this->schema || 0 === strcasecmp($table->schema, $this->schema));
    }

    public function names(string $table): bool
    {
        return 1 === preg_match('/(?<![\w$])'.preg_quote($table, '/').'(?![\w$])/i', $this->body);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['name' => $this->name, 'table' => $this->visible ? $this->table : $this->schema.'.'.$this->table, 'timing' => $this->timing, 'events' => $this->events]
            + ($this->enabled ? [] : ['enabled' => false]);
    }
}
