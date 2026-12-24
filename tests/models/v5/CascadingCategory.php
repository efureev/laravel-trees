<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

/**
 * Listens to `deleting` ahead of the package, which is what `booting()` is for: vetoes the delete on
 * demand, and otherwise takes the children along.
 */
class CascadingCategory extends AbstractModel
{
    public static bool $veto = false;

    protected $fillable = ['title'];

    protected $table = 'categories';

    protected static function booting(): void
    {
        static::deleting(
            static function (self $node) {
                if (static::$veto) {
                    return false;
                }

                $node->children()->get()->each->delete();

                // Anything but null would keep the listeners after this one from being called.
                return null;
            }
        );
    }
}
