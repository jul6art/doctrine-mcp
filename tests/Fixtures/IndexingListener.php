<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;

#[AsDoctrineListener(event: Events::postFlush)]
final class IndexingListener
{
}
