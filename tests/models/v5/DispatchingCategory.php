<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

/**
 * Announces its deletes with an event class of the application's own. Eloquent asks that one first,
 * and leaves the others out when it gets an answer.
 */
class DispatchingCategory extends Category
{
    protected $dispatchesEvents = ['deleting' => CategoryIsGoing::class];
}
