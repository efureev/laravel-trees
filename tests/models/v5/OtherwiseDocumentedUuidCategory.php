<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The same with the method taken from the other trait: both name the key.
 */
class OtherwiseDocumentedUuidCategory extends Model
{
    use UseTree, HasUuids {
        UseTree::uniqueIds insteadof HasUuids;
    }

    protected $fillable = ['title'];

    protected $table = 'documented_uuid_categories';

    public $timestamps = false;
}
