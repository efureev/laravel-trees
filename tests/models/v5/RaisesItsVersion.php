<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Builder;

/**
 * Raises the version of the row with every update, by the method Eloquent has for counters.
 */
trait RaisesItsVersion
{
    /** Ahead of the update, in a statement of its own, or together with it. */
    public static bool $isAhead = false;

    protected function performUpdate(Builder $query)
    {
        if (static::$isAhead) {
            $this->increment('version');

            return parent::performUpdate($query);
        }

        return $this->increment('version', 1, $this->getDirty()) !== false;
    }
}
