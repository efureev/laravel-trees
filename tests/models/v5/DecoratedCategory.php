<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Has an order of its own and counts its goods on every query, as a model for a list would.
 */
class DecoratedCategory extends AbstractMultiModel
{
    protected $fillable = ['title'];

    protected $table = 'decorated_categories';

    protected $withCount = ['goods'];

    protected static function booted(): void
    {
        static::addGlobalScope('by-title', static fn(Builder $query) => $query->orderBy('title'));
    }

    public function goods(): HasMany
    {
        return $this->hasMany(NonTreeModel::class, 'category_id');
    }
}
