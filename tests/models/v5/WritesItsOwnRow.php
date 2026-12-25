<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Writes the row with statements of the model's own, the way a package with optimistic locks or an
 * audit trail does. Which ones is up to the test.
 */
trait WritesItsOwnRow
{
    /** @var (Closure(Builder<self>, array<string, mixed>): mixed)|null */
    public static ?Closure $update = null;

    /** @var (Closure(Builder<self>, self): mixed)|null */
    public static ?Closure $delete = null;

    protected function performUpdate(Builder $query)
    {
        if (static::$update === null) {
            return parent::performUpdate($query);
        }

        if ($this->fireModelEvent('updating') === false) {
            return false;
        }

        if (($dirty = $this->getDirty()) !== []) {
            (static::$update)($this->setKeysForSaveQuery($query), $dirty);

            $this->syncChanges();
            $this->fireModelEvent('updated', false);
        }

        return true;
    }

    protected function performDeleteOnModel()
    {
        if (static::$delete === null) {
            parent::performDeleteOnModel();

            return;
        }

        (static::$delete)($this->newModelQuery(), $this);

        $this->exists = false;
    }
}
