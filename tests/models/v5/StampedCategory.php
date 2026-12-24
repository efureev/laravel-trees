<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

/**
 * Timestamps on, the way Eloquent has them unless told otherwise. Every save then has a changed
 * column to write, whatever the tree makes of it.
 */
class StampedCategory extends AbstractModel
{
    public $timestamps = true;

    protected $fillable = ['title'];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $table = 'stamped_categories';
}
