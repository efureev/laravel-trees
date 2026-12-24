<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;
use Fureev\Trees\Strategy\ChildrenHandler;
use Illuminate\Database\Eloquent\Model;

class CallbackChildrenHandler implements ChildrenHandler
{
    public static ?Closure $callback = null;

    public function handle(Model $model): void
    {
        (static::$callback)($model);
    }
}
