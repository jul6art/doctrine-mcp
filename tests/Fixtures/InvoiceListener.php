<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures;

use Doctrine\ORM\Mapping as ORM;

final class InvoiceListener
{
    #[ORM\PreUpdate]
    public function recompute(): void
    {
    }
}
