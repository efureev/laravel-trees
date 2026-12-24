<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\Config\Builder;
use Fureev\Trees\Config\FieldType;

/**
 * Keyed by `$table->id()`, a big integer, so the parent column has to be one as well.
 */
class BigParentCategory extends Category
{
    protected static function buildTree(): Builder
    {
        $builder = Builder::default();
        $builder->parent()->setType(FieldType::UnsignedBigInteger);

        return $builder;
    }
}
