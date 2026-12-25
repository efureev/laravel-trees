<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Illuminate\Database\Eloquent\Builder;

/**
 * What a trait of the application's own, or of another package, does to a model.
 */
trait OverridesEloquent
{
    /** @var list<string> */
    public array $calls = [];

    public function touchOwners()
    {
        $this->calls[] = __FUNCTION__;

        parent::touchOwners();
    }

    protected function getAttributesForInsert()
    {
        $this->calls[] = __FUNCTION__;

        $values = parent::getAttributesForInsert();

        return array_replace($values, ['title' => trim($values['title'])]);
    }

    /**
     * An optimistic lock in short.
     */
    protected function performUpdate(Builder $query)
    {
        $this->calls[] = __FUNCTION__;

        return parent::performUpdate($query->where('title', '<>', 'locked'));
    }

    /**
     * The same for a delete. The method of Eloquent's takes no query to add the condition to.
     */
    protected function performDeleteOnModel()
    {
        $this->calls[] = __FUNCTION__;

        $this->setKeysForSaveQuery($this->newModelQuery())->where('title', '<>', 'locked')->delete();

        $this->exists = false;
    }

    protected function performInsertOrIgnore($query, $uniqueBy = null)
    {
        $this->calls[] = __FUNCTION__;

        return parent::performInsertOrIgnore($query, $uniqueBy);
    }
}
