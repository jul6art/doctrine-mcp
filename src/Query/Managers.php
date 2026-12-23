<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\DoctrineMcp\Mapping\FreshMetadata;
use Jul6Art\DoctrineMcp\Tool\ToolException;

final readonly class Managers
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    public function name(?string $name): string
    {
        $name ??= $this->registry->getDefaultManagerName();
        $names = array_keys($this->registry->getManagerNames());
        if (!\in_array($name, $names, true)) {
            throw new ToolException('unknown_manager', \sprintf('There is no entity manager named "%s".', $name), 'Entity managers: '.implode(', ', $names).'.');
        }

        return $name;
    }

    public function get(string $name): EntityManagerInterface
    {
        $manager = $this->registry->getManager($name);
        if (!$manager instanceof EntityManagerInterface) {
            throw new ToolException('unknown_manager', \sprintf('"%s" is not an entity manager of the ORM.', $name), 'Use another one.');
        }

        return FreshMetadata::of($manager);
    }
}
