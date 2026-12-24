<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;

/**
 * Listens ahead of the package, which registers its own when the traits are booted. A trait named
 * before `UseTree` in the same class does the same.
 */
class EarlyListenerCategory extends Category
{
    /** @var array<string, Closure(static): mixed> */
    public static array $listeners = [];

    protected static function booting(): void
    {
        foreach (['creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted'] as $event) {
            static::$event(
                static function (self $node) use ($event) {
                    $listener = (static::$listeners[$event] ?? null);
                    unset(static::$listeners[$event]);

                    return $listener === null ? null : $listener($node);
                }
            );
        }
    }
}
