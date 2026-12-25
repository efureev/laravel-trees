<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation\Models;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The model of the documentation that goes to the trash.
 */
class Page extends Model
{
    use SoftDeletes;
    /** @use UseTree<static> */
    use UseTree;

    protected $guarded = [];
}
