<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Fixtures\Entity;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Paid = 'paid';
}
