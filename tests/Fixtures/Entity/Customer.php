<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Customer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    public string $email = '';

    #[ORM\Column]
    public bool $active = true;

    /**
     * @var Collection<int, Invoice>
     */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'customer', fetch: 'EXTRA_LAZY')]
    public Collection $invoices;

    public function __construct()
    {
        $this->invoices = new ArrayCollection();
    }
}
