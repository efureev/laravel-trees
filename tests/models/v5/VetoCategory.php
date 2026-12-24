<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Vetoes its own `deleting` and `restoring` events on demand. Eloquent lets a listener abort
 * either by returning false, and the package checks for that — but nothing exercised the check.
 */
class VetoCategory extends AbstractModel
{
    use SoftDeletes;

    public static bool $veto = false;

    protected $fillable = ['title'];

    protected $table = 'veto_categories';

    protected static function booted(): void
    {
        static::deleting(static fn() => static::$veto ? false : null);
        static::restoring(static fn() => static::$veto ? false : null);
    }

    /**
     * Had to be spelled out before the repair became part of the package's own builder, and still
     * is, so that the tests on this model can be run against 7.0.0.
     */
    public function newEloquentBuilder($query): FixingQueryBuilder
    {
        return new FixingQueryBuilder($query);
    }
}
