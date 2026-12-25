<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

/**
 * An optimistic lock where Eloquent has a place for it: the row is written as long as it still holds
 * what the model was read with.
 */
class LockingCategory extends Category
{
    protected function setKeysForSaveQuery($query)
    {
        return parent::setKeysForSaveQuery($query)->where('title', $this->getOriginal('title'));
    }
}
