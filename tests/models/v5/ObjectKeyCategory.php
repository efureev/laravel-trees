<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Casts\AsStringable;

/**
 * Its key is an object, the way it is in applications with a class for each kind of id.
 */
class ObjectKeyCategory extends Category
{
    protected $casts = ['id' => AsStringable::class];
}
