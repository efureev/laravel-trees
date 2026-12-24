<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

final readonly class CategoryIsGoing
{
    public function __construct(public DispatchingCategory $node)
    {
    }
}
