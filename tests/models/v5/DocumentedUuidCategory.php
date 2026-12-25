<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Word for word what docs/AdvancedTreeConfig.md says about UUID keys: both traits in one class,
 * where the other test models take one of the two from their parent.
 */
class DocumentedUuidCategory extends Model
{
    use UseTree, HasUuids {
        HasUuids::uniqueIds insteadof UseTree;
    }

    protected $fillable = ['title'];

    protected $table = 'documented_uuid_categories';

    public $timestamps = false;
}
