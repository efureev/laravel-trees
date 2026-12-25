<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Concerns\HasUniqueStringIds;
use Illuminate\Database\Eloquent\Model;

/**
 * String keys of the application's own making: neither UUIDs nor ULIDs.
 */
class OwnKeyCategory extends Model
{
    use HasUniqueStringIds;
    use UseTree;

    private static int $last = 0;

    public $timestamps = false;

    protected $table = 'own_key_categories';

    protected $guarded = [];

    public function newUniqueId(): string
    {
        return 'node-' . ++self::$last;
    }

    protected function isValidUniqueId($value): bool
    {
        return is_string($value);
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['id'];
    }
}
