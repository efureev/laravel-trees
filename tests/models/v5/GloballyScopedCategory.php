<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Builder;

/**
 * Carries a global scope of its own, as a tenant or a visibility filter would. It names its
 * column unqualified on purpose: that is how most scopes are written.
 *
 * @property string $title
 */
class GloballyScopedCategory extends AbstractMultiModel
{
    protected $fillable = ['title'];

    protected $table = 'globally_scoped_categories';

    protected static function booted(): void
    {
        static::addGlobalScope(
            'not-foreign',
            static fn(Builder $query) => $query->where('title', '<>', 'foreign')
        );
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
