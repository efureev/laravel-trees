<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;

/**
 * Fires its events through a method of its own, the way a model does that logs them.
 */
class WrappedEventsCategory extends Category
{
    protected function fireModelEvent($event, $halt = true)
    {
        return $this->logged(fn() => parent::fireModelEvent($event, $halt));
    }

    private function logged(Closure $fire): mixed
    {
        return $fire();
    }
}
