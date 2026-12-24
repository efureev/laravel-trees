<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;
use Fureev\Trees\Strategy\DeleteStrategy;
use Illuminate\Database\Eloquent\Model;

/**
 * Removes the rows whether or not it was asked to, or does what the test says.
 */
class RemovingDeleter implements DeleteStrategy
{
    public static ?Closure $callback = null;

    public function handle(Model $model, bool $forceDelete): mixed
    {
        if (static::$callback !== null) {
            return (static::$callback)($model);
        }

        return $model->newNestedSetQuery()->descendantsQuery(null, true)->forceDelete();
    }
}
