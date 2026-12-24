<?php

declare(strict_types=1);

namespace Fureev\Trees\Healthy;

use Illuminate\Database\Query\Builder;

/**
 * Counts the nodes whose `parent_id` names a row that is not there.
 *
 * This is what a query-level delete leaves behind: the row goes, the children keep pointing at
 * it, and nothing else about the tree looks wrong. The bounds still nest, so no other check
 * notices.
 *
 * A left join and a null test. The previous version asked the same question with a correlated
 * `not exists` per row, which had to build a second builder to avoid the query referencing
 * itself.
 */
final readonly class MissingParentCheck extends AbstractCheck
{
    #[\Override]
    protected function query(): Builder
    {
        $keyName = $this->model->getKeyName();
        $parent  = (string)$this->model->parentAttribute();

        return $this->nodes([$parent], 'c')
            ->leftJoinSub($this->nodes([$keyName]), 'p', "p.$keyName", '=', "c.$parent")
            ->whereNotNull("c.$parent")
            ->whereNull("p.$keyName");
    }
}
