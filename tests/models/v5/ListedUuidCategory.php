<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The key is named by the attribute and once more in the list of unique ids, which the traits read
 * before the attribute has had its turn.
 */
#[Table('listed_uuid_categories', key: 'uuid', timestamps: false)]
class ListedUuidCategory extends Model
{
    use UseTree;
    use HasUuids;

    protected $guarded = [];

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
