<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * An integer key, and a UUID for the world outside.
 */
class PublicUuidCategory extends AbstractModel
{
    use HasUuids;

    protected $fillable = ['title'];

    protected $table = 'public_uuid_categories';

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
