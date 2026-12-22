<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Archive;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'old_invoice')]
class Invoice
{
    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $number = '';
}
