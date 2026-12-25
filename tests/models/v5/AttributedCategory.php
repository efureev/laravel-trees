<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Says everything about its table with attributes, the way Laravel 13 has it.
 */
#[Table('attributed_categories', key: 'code', keyType: 'string', incrementing: false, timestamps: false)]
#[Fillable('code', 'title')]
class AttributedCategory extends Model
{
    use UseTree;
}
