<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Bridge;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;
use Jul6Art\AuditBundle\Attribute\Auditable;
use Jul6Art\CoreBundle\Attribute\Purgeable;
use Jul6Art\PushBundle\Attribute\Asyncable;
use Jul6Art\PushBundle\Attribute\BroadcastableEntity;

/**
 * An entity that carries the attributes of every package a bridge reads.
 */
#[ORM\Entity]
#[ApiResource(operations: [new Get(), new GetCollection(parameters: ['title' => new QueryParameter()])])]
#[Asyncable(\stdClass::class, ['postUpdate'])]
#[Auditable(onDelete: false, ignoredFields: ['iban'])]
#[BroadcastableEntity(changedFields: ['title'])]
#[Purgeable('deletedAt', '-3 months')]
class Contract
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 80)]
    public string $title = '';

    #[ORM\Column(type: 'encrypted_string')]
    public string $iban = '';

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;
}
