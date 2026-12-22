<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

final readonly class ToolDefinition
{
    /**
     * @param array<string, array<string, mixed>> $properties the JSON schema of each argument
     * @param list<string>                        $required
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public array $properties = [],
        public array $required = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            // An empty PHP array would become a JSON list.
            'properties' => [] === $this->properties ? new \stdClass() : $this->properties,
            'required' => $this->required,
            'additionalProperties' => false,
        ];
    }
}
