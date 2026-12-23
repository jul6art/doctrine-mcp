<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Mapping;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Doctrine trusts its metadata cache without looking at the date of the files. With a cache that outlives the process, or
 * with debug off, a changed entity would be described as it was. Every call reads the code instead, and leaves the cache of
 * the application alone.
 */
final class FreshMetadata
{
    /**
     * @template T of EntityManagerInterface
     *
     * @param T $manager
     *
     * @return T
     */
    public static function of(EntityManagerInterface $manager): EntityManagerInterface
    {
        $manager->getMetadataFactory()->setCache(new ArrayAdapter());

        return $manager;
    }
}
