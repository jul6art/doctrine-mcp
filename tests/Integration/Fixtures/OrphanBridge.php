<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Integration\Fixtures;

use Acme\UnknownPackage\SomeBaseClass;

/**
 * What a bridge looks like when its package is not there: loading this class is a fatal error.
 */
final class OrphanBridge extends SomeBaseClass
{
}
