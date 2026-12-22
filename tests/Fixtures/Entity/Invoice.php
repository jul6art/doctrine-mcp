<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Jul6Art\DoctrineMcp\Tests\Fixtures\InvoiceListener;

#[ORM\Entity]
#[ORM\Table(name: 'fac')]
#[ORM\Index(name: 'idx_fac_status', fields: ['status'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\EntityListeners([InvoiceListener::class])]
class Invoice extends Timestamped
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(name: 'num_fac', length: 20, unique: true)]
    public string $number = '';

    #[ORM\Column(length: 10, options: ['default' => 'draft'])]
    public InvoiceStatus $status = InvoiceStatus::Draft;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    public string $total = '0';

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Embedded(columnPrefix: 'billing_')]
    public Address $billing;

    #[ORM\ManyToOne(inversedBy: 'invoices')]
    #[ORM\JoinColumn(name: 'cli_id', nullable: false)]
    public ?Customer $customer = null;

    /**
     * @var Collection<int, InvoiceLine>
     */
    #[ORM\OneToMany(targetEntity: InvoiceLine::class, mappedBy: 'invoice', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $lines;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class)]
    #[ORM\JoinTable(name: 'fac_tag')]
    public Collection $tags;

    public function __construct()
    {
        $this->billing = new Address();
        $this->lines = new ArrayCollection();
        $this->tags = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function stamp(): void
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
