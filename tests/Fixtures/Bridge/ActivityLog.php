<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Bridge;

use Doctrine\ORM\Mapping as ORM;
use Jul6Art\AuditBundle\Entity\AuditLog;

#[ORM\Entity]
class ActivityLog extends AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;
}
