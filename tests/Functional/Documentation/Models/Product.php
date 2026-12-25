<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the categories of the documentation are for. It is no node itself.
 */
class Product extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
