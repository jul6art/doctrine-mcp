<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class InvoiceLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'fac_id', nullable: false, onDelete: 'CASCADE')]
    public ?Invoice $invoice = null;
}
