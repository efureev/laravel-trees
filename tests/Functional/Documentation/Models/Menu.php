<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation\Models;

use Fureev\Trees\Config\Builder;
use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Model;

/**
 * The model of the documentation that has many trees in its table.
 */
class Menu extends Model
{
    /** @use UseTree<static> */
    use UseTree;

    protected $guarded = [];

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti();
    }
}
