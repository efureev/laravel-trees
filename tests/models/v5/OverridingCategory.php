<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;

/**
 * Uses the tree and another trait side by side. Two traits that bring the same method do not go
 * into one class, so whatever the package takes from Eloquent the other one can not have.
 */
class OverridingCategory extends Category
{
    /** @use UseTree<static> */
    use UseTree;
    use OverridesEloquent;
}
