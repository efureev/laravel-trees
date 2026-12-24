<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Fureev\Trees\Config\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Both delete strategies replaced. What becomes of the children is up to the test, which says so
 * in `CallbackChildrenHandler::$callback`.
 */
class CallbackCategory extends AbstractModel
{
    use SoftDeletes;

    protected $fillable = ['title'];

    protected $table = 'callback_categories';

    protected static function buildTree(): Builder
    {
        return Builder::default()
            ->setChildrenHandlerOnDelete(CallbackChildrenHandler::class)
            ->setDeleterWithChildren(RemovingDeleter::class);
    }
}
