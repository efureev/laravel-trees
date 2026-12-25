<?php

declare(strict_types=1);

namespace Fureev\Trees\Healthy;

use Illuminate\Database\Query\Builder;

/**
 * Counts the nodes whose `parent_id` disagrees with where they actually sit.
 *
 * One join, on the primary key. The previous version joined three copies of the table and
 * filtered them with inequalities, which no index helps: twenty seconds at twenty thousand rows,
 * and quadratic from there. It also counted (child, parent, intermediate) triples rather than
 * nodes, so the same single defect scored higher on a bigger tree.
 *
 * Three things make a parent wrong. It may not enclose the child at all, which is what the old
 * check looked for. It may be another number of levels up than one, which catches a corrupted `lvl`.
 * Or the bounds may put the child somewhere else than the parent and the level say: inside a node
 * that is no ancestor of it, or astride one. Every node is inside as many others as its level says,
 * the root inside none, so walking the bounds in order and counting the open ones finds that in one
 * pass, whichever node is in the way.
 */
final readonly class WrongParentCheck extends AbstractCheck
{
    #[\Override]
    protected function query(): Builder
    {
        $keyName = $this->model->getKeyName();
        $config  = $this->model->getTreeConfig();
        $columns = $config->columnsNames();
        $grammar = $this->model->getQuery()->getGrammar();

        $left   = (string)$config->left;
        $right  = (string)$config->right;
        $parent = (string)$config->parent;

        // Written by hand, a name needs the prefix of the table as much as anywhere else.
        $depth       = $grammar->wrap('d.depth');
        $childLevel  = $grammar->wrap("c.$config->level");
        $parentLevel = $grammar->wrap("p.$config->level");

        return $this->nodes([$keyName, ...$columns], 'c')
            ->joinSub($this->depths(), 'd', 'd.node', '=', "c.$keyName")
            ->leftJoinSub($this->nodes([$keyName, ...$columns]), 'p', "p.$keyName", '=', "c.$parent")
            ->where(
                static function (Builder $query) use ($left, $right, $childLevel, $parentLevel, $depth, $config) {
                    $query
                        ->whereColumn("p.$left", '>=', "c.$left")
                        ->orWhereColumn("c.$right", '>=', "p.$right")
                        ->orWhereRaw("$childLevel <> $parentLevel + 1")
                        ->orWhereRaw("$childLevel <> $depth");

                    if ($config->isMulti()) {
                        $query->orWhereColumn("c.$config->tree", '<>', "p.$config->tree");
                    }
                }
            )
            // A parent that is not there is what MissingParentCheck counts.
            ->where(
                static fn(Builder $query) => $query->whereNotNull("p.$keyName")->orWhereNull("c.$parent")
            );
    }

    /**
     * How many nodes each one is inside of, going by the bounds alone: (node, depth).
     */
    private function depths(): Builder
    {
        $config = $this->model->getTreeConfig();
        $bounds = fn(string $column, int $step) => $this->nodes(
            array_filter(
                [
                    $this->model->getKeyName() . ' as node',
                    "$column as bound",
                    $config->isMulti() ? "$config->tree as tree" : null,
                ]
            )
        )->selectRaw("$step as step");

        $grammar   = $this->model->getQuery()->getGrammar();
        $bound     = $grammar->wrap('b.bound');
        $step      = $grammar->wrap('b.step');
        $partition = $config->isMulti() ? "partition by {$grammar->wrap('b.tree')} " : '';

        $open = $this->nodes([])->newQuery()
            ->fromSub($bounds((string)$config->left, 1)->unionAll($bounds((string)$config->right, -1)), 'b')
            ->select(['b.node', 'b.step'])
            ->selectRaw("sum($step) over ({$partition}order by $bound, $step) - 1 as depth");

        return $open->newQuery()->fromSub($open, 'o')->where('o.step', 1)->select(['o.node', 'o.depth']);
    }
}
