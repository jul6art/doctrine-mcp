<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Query;

final class CollectedEntities
{
    public bool $select = false;

    /**
     * @var array<string, class-string> by DQL alias
     */
    public array $classes = [];
}
