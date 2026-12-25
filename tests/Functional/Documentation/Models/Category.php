<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation\Models;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Model;

/**
 * The model of the documentation that has one tree in its table.
 */
class Category extends Model
{
    /** @use UseTree<static> */
    use UseTree;

    protected $guarded = [];
}
