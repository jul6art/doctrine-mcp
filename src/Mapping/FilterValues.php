<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Doctrine\ORM\EntityManagerInterface;

/**
 * The SQL filters that the developer turns on in doctrine_mcp.filters, with their values, because the application only does it
 * during a request. Applied when one of our tools runs, never when the application does.
 */
final readonly class FilterValues
{
    public const string PARAMETER = 'doctrine_mcp.filters';

    /**
     * @var array<string, array<string, scalar|list<scalar>>> by filter, then by parameter
     */
    private array $values;

    /**
     * @param array<string, array<string, scalar|list<scalar>|null>> $values null when an environment variable is not set
     */
    public function __construct(array $values = [])
    {
        $given = [];
        foreach ($values as $name => $parameters) {
            $set = array_filter($parameters, static fn (mixed $value): bool => null !== $value);
            // Half of its values would make a condition that nobody asked for: the filter stays as the application has it.
            if (\count($set) === \count($parameters)) {
                $given[$name] = $set;
            }
        }
        $this->values = $given;
    }

    /**
     * @template T of EntityManagerInterface
     *
     * @param T $manager
     *
     * @return T
     */
    public function applyTo(EntityManagerInterface $manager): EntityManagerInterface
    {
        $filters = $manager->getFilters();
        foreach ($this->values as $name => $parameters) {
            if (!$filters->has($name)) {
                continue;
            }
            $filter = $filters->enable($name);
            foreach ($parameters as $parameter => $value) {
                \is_array($value) ? $filter->setParameterList($parameter, $value) : $filter->setParameter($parameter, $value);
            }
        }

        return $manager;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }
}
