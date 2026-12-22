<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CardPayment extends Payment
{
    #[ORM\Column(length: 4)]
    public string $lastDigits = '';
}
