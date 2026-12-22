<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

final readonly class ToolInput
{
    /**
     * @param array<array-key, mixed> $values
     */
    private function __construct(private array $values)
    {
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function of(ToolDefinition $definition, array $values): self
    {
        // Several clients send null for an argument that was left out.
        $values = array_filter($values, static fn (mixed $value): bool => null !== $value);
        $known = array_keys($definition->properties);
        $expected = [] === $known ? 'This tool takes no argument.' : 'Arguments: '.implode(', ', $known).'.';

        $unknown = array_diff(array_map(strval(...), array_keys($values)), $known);
        if ([] !== $unknown) {
            throw new ToolException('invalid_input', \sprintf('Unknown argument "%s".', implode('", "', $unknown)), $expected);
        }
        $missing = array_diff($definition->required, array_keys($values));
        if ([] !== $missing) {
            throw new ToolException('invalid_input', \sprintf('Missing argument "%s".', implode('", "', $missing)), $expected);
        }

        return new self($values);
    }

    public function text(string $name): ?string
    {
        $value = $this->values[$name] ?? null;
        if (null === $value) {
            return null;
        }
        if (!\is_string($value) || '' === trim($value)) {
            throw new ToolException('invalid_input', \sprintf('"%s" must be a non-empty string.', $name), 'Fix this argument and call the tool again.');
        }

        return trim($value);
    }

    public function requiredText(string $name): string
    {
        return $this->text($name) ?? throw new ToolException('invalid_input', \sprintf('Missing argument "%s".', $name), 'Add it and call the tool again.');
    }

    /**
     * @param int<1, max> $default
     * @param int<1, max> $maximum
     *
     * @return int<1, max>
     */
    public function count(string $name, int $default, int $maximum): int
    {
        $value = $this->values[$name] ?? $default;
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < 1 || $value > $maximum) {
            throw new ToolException('invalid_input', \sprintf('"%s" must be an integer from 1 to %d.', $name, $maximum), 'Fix this argument and call the tool again.');
        }

        return $value;
    }

    /**
     * @return array<array-key, scalar|null>
     */
    public function scalars(string $name): array
    {
        $values = $this->values[$name] ?? [];
        $scalars = [];
        foreach (\is_array($values) ? $values : [$values] as $key => $value) {
            if (!\is_array($values) || (null !== $value && !\is_scalar($value))) {
                throw new ToolException('invalid_input', \sprintf('"%s" must be an object of simple values.', $name), 'Example: {"status": "paid"}.');
            }
            $scalars[$key] = $value;
        }

        return $scalars;
    }
}
