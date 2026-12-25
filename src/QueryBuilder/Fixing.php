<?php

declare(strict_types=1);

namespace Fureev\Trees\QueryBuilder;

use Fureev\Trees\Contracts\TreeModel;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\TreeNeedValueException;
use Fureev\Trees\QueryBuilderV2;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\Expression;

/**
 * Rebuilds the bounds of a tree from its `parent_id` links.
 *
 * This carried a warning that it was neither verified nor tested since v5. It is tested now —
 * a broken tree, a broken subtree, several trees at once, an orphan, a cycle of parent links,
 * a tree with no root at all — and repairing an orphan or a cycle was fixed in the course of
 * writing those tests. The warning is gone with the reason for it.
 *
 * It still rewrites every bound it touches, so it is a last resort rather than maintenance.
 *
 * @mixin QueryBuilderV2<Model&TreeModel>
 */
trait Fixing
{
    /**
     * Repairs every tree in the table, one after another.
     *
     * A node belongs to the tree its parents lead to. Where the tree column disagrees, the column
     * is what gets corrected, and the node counts once for that and once for its new bounds.
     *
     * @return array<array-key, int> The number of changed nodes per tree
     */
    public function fixMultiTree(): array
    {
        if (!$this->model->isMulti()) {
            return (array)$this->fixTree();
        }

        $treeName = (string)$this->model->treeAttribute();
        $moved    = $this->areTreesApart() ? [] : $this->alignTreesWithParents();

        // The ids come from the rows rather than from the roots, so that a tree that lost its
        // root is on the list as well. A row with no tree id is in none of them.
        $trees = $this->model
            ->newNestedSetQuery()
            ->toBase()
            ->whereNotNull($treeName)
            ->select($treeName)
            ->distinct()
            ->reorder($treeName)
            ->pluck($treeName);

        $list = [];
        foreach ($trees as $treeId) {
            $list[$treeId] = ($this->fixWholeTree($treeId) + ($moved[$treeId] ?? 0));
        }

        return $list;
    }

    /**
     * Fixes the tree based on parentage info.
     *
     * A node whose `parent_id` names a row that is gone, and a node caught in a cycle of parent
     * links, are re-attached to the root of the tree being repaired. Neither can be placed from
     * its own link, and the root is the one place known to be there — using the bounds instead
     * would contradict the whole method, which treats them as the damage to repair.
     *
     * For the same reason a whole tree is picked by its tree column. Only a branch has nothing
     * but bounds to tell which nodes belong to it. When they take in a node that has its parent
     * elsewhere, the damage is not confined to the branch, and the tree is repaired whole.
     *
     * Without a root, a multi-tree model has every tree repaired.
     *
     * @param (Model&TreeModel)|null $root
     *
     * @return int The number of changed nodes
     */
    public function fixTree(?Model $root = null): int
    {
        if ($root === null) {
            return $this->model->isMulti() ? array_sum($this->fixMultiTree()) : $this->fixWholeTree(null);
        }

        // The bounds of the node decide what belongs to its branch and where it is numbered from, so
        // they come from the row. The model in hand may have been read before the last write.
        $stored  = $this->storedNode($root);
        $changed = ($stored->isRoot() ? null : $this->fixBranch($stored));

        $changed ??= ($this->model->isMulti() && !$this->areTreesApart())
            ? array_sum($this->fixMultiTree())
            : $this->fixWholeTree($stored->treeValue());

        $this->tellPosition($root, $this->storedNode($root));

        return $changed;
    }

    /**
     * @param Model&TreeModel $node
     *
     * @return Model&TreeModel
     */
    private function storedNode(Model $node): Model
    {
        $query = $node->newQueryWithoutScopes();
        $query->getQuery()->useWritePdo();

        return $query->findOrFail($node->getKey());
    }

    /**
     * Give a model the tree columns of its row, and leave what the caller has changed on it alone.
     *
     * @param Model&TreeModel $node
     * @param Model&TreeModel $stored
     */
    private function tellPosition(Model $node, Model $stored): void
    {
        $columns = $stored->getTreeConfig()->columnsNames();

        $node->setRawAttributes(
            array_replace($node->getAttributes(), array_intersect_key($stored->getAttributes(), array_flip($columns)))
        );
        $node->syncOriginalAttributes($columns);
    }

    /**
     * @param Model&TreeModel $node
     *
     * @return int|null Null when the damage is not confined to the branch
     */
    private function fixBranch(Model $node): ?int
    {
        $nodes = $this->nodesByParent($this->model->newNestedSetQuery()->whereDescendantOf($node));

        $isWhole = (
            $this->presentParents($nodes, $node->getKey()) === [] &&
            $this->parentsOfHidden($nodes, $node->getKey()) === []
        );

        return $isWhole ? $this->fixNodes($nodes, $node) : null;
    }

    /**
     * @param int|string|null $treeId Null for a single tree, and for the rows that name none
     *
     * @throws Exception When a part of the tree is out of reach of the model's queries
     */
    private function fixWholeTree(int|string|null $treeId): int
    {
        $query = $this->model->newNestedSetQuery();

        if ($this->model->isMulti()) {
            $query->where((string)$this->model->treeAttribute(), $treeId);
        }

        $nodes = $this->nodesByParent($query);

        // Taking such a parent for one that is gone would overwrite a link that is right.
        if (($present = $this->presentParents($nodes)) !== []) {
            throw new Exception(
                'Can not repair the tree: it has nodes under #' . implode(', #', $present) .
                ', which exists, but not among the nodes of this tree the model can see.'
            );
        }

        // And numbering the tree without the nodes nobody sees would lay it on top of them.
        if (($present = $this->parentsOfHidden($nodes)) !== []) {
            throw new Exception(
                'Can not repair the tree: under #' . implode(', #', $present) .
                ' it has nodes the model can not see.'
            );
        }

        return $this->fixNodes($nodes);
    }

    /**
     * Which of the parents missing from the given nodes are in the table all the same?
     *
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     *
     * @return array<int, int|string>
     */
    private function presentParents(array $dictionary, int|string|null $parentId = null): array
    {
        $keys = [];

        foreach ($dictionary as $nodes) {
            foreach ($nodes as $node) {
                $keys[$node->getKey()] = true;
            }
        }

        $missing = array_keys(array_diff_key($dictionary, $keys, ['' => true, ($parentId ?? '') => true]));
        $present = [];

        foreach (array_chunk($missing, 1000) as $chunk) {
            $query = $this->model->newQueryWithoutScopes()->whereKey($chunk)->toBase();

            array_push($present, ...$query->pluck($this->model->getKeyName()));
        }

        return $present;
    }

    /**
     * Which of the given nodes have children that a scope of the model hides?
     *
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     *
     * @return array<int, int|string>
     */
    private function parentsOfHidden(array $dictionary, int|string|null $parentId = null): array
    {
        $keyName = $this->model->getKeyName();
        $visible = $this->model->newNestedSetQuery()->toBase()->reorder()->select($keyName);

        if ($visible->wheres === []) {
            return [];
        }

        $parentName = (string)$this->model->parentAttribute();
        $parents    = [];
        $keys       = array_map(static fn(Model $node) => $node->getKey(), array_merge(...array_values($dictionary)));

        if ($parentId !== null) {
            $keys[] = $parentId;
        }

        foreach (array_chunk($keys, 1000) as $chunk) {
            $query = $this->model->newQueryWithoutScopes()->toBase()
                ->whereIn($parentName, $chunk)
                ->whereNotIn($keyName, $visible);

            array_push($parents, ...$query->select($parentName)->distinct()->reorder()->pluck($parentName));
        }

        return $parents;
    }

    /**
     * Is every node in the same tree as its parent?
     */
    private function areTreesApart(): bool
    {
        $tree  = (string)$this->model->treeAttribute();
        $nodes = fn() => $this->model->newNestedSetQuery()->toBase()->select(
            [
                $this->model->getKeyName(),
                (string)$this->model->parentAttribute(),
                $tree,
            ]
        );

        return $this->model
            ->newQueryWithoutScopes()
            ->toBase()
            ->newQuery()
            ->fromSub($nodes(), 'n')
            ->joinSub($nodes(), 'p', 'p.' . $this->model->getKeyName(), '=', 'n.' . $this->model->parentAttribute())
            ->whereNotNull("p.$tree")
            ->where(
                static fn(Query $query) => $query->whereColumn("n.$tree", '<>', "p.$tree")->orWhereNull("n.$tree")
            )
            ->doesntExist();
    }

    /**
     * Puts every node in the tree of the node its parents lead up to.
     *
     * @return array<array-key, int> The number of nodes that changed trees, per tree they are in now
     */
    private function alignTreesWithParents(): array
    {
        $keyName    = $this->model->getKeyName();
        $parentName = (string)$this->model->parentAttribute();
        $treeName   = (string)$this->model->treeAttribute();

        $rows = $this->model
            ->newNestedSetQuery()
            ->toBase()
            ->get([$keyName, $parentName, $treeName])
            ->keyBy($keyName)
            ->all();

        $trees = [];
        $moves = [];

        foreach (array_keys($rows) as $key) {
            $path = [];

            // Up to the top, to a node that is settled already, or round to where a cycle closes.
            while (!array_key_exists($key, $trees) && !isset($path[$key])) {
                $path[$key] = true;
                $parent     = $rows[$key]->$parentName;

                if ($parent === null || !isset($rows[$parent])) {
                    break;
                }

                $key = $parent;
            }

            $tree   = ($trees[$key] ?? $rows[$key]->$treeName);
            $trees += array_fill_keys(array_keys($path), $tree);
        }

        foreach ($trees as $key => $tree) {
            if ($tree !== null && $tree !== $rows[$key]->$treeName) {
                $moves[$tree][] = $key;
            }
        }

        foreach ($moves as $tree => $keys) {
            foreach (array_chunk($keys, 1000) as $chunk) {
                $this->model->newNestedSetQuery()->whereKey($chunk)->update([$treeName => $tree]);
            }
        }

        return array_map(count(...), $moves);
    }

    /**
     * The nodes grouped by the key of their parent, the roots under an empty string.
     *
     * @param QueryBuilderV2<Model&TreeModel> $query
     *
     * @return array<array-key, array<int, Model&TreeModel>>
     */
    private function nodesByParent(QueryBuilderV2 $query): array
    {
        $columns   = $this->model->getTreeConfig()->columnsNames();
        $columns[] = $this->model->getKeyName();

        $nodes = [];

        /** @var Model&TreeModel $node */
        foreach ($query->defaultOrder()->get($columns) as $node) {
            $nodes[($node->parentValue() ?? '')][] = $node;
        }

        return $nodes;
    }

    /**
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     * @param (Model&TreeModel)|null $parent
     */
    protected function fixNodes(array &$dictionary, ?Model $parent = null): int
    {
        $parentId    = $parent?->getKey();
        $parentLevel = $parent ? $parent->levelValue() : 0;
        $cut         = $parent ? (abs($parent->leftValue()) + 1) : 1;

        $updated = [];
        $moved   = 0;

        // Before numbering, not after: a group left out of the walk keeps the bounds it had, and
        // the nodes that were renumbered land on top of it. Repairing a tree used to be able to
        // leave it worse than it started.
        static::reattachUnreachable($dictionary, $parentId);

        $cut = static::reorderNodes($dictionary, $updated, $parentId, $cut, $parentLevel);

        if ($parent && ($grown = $cut - abs($parent->rightValue())) !== 0) {
            // newNestedSetQuery(), so that the trashed nodes further along move with the rest.
            $moved = $parent->newNestedSetQuery()->makeGap((abs($parent->rightValue()) + 1), $grown);

            $updated[] = $parent->setAttribute((string)$parent->rightAttribute(), $cut);
        }

        foreach ($updated as $model) {
            $model->saveQuietly();
        }

        return (count($updated) + $moved);
    }

    /**
     * Hangs what the walk cannot reach from the root of the tree being repaired.
     *
     * Two things put a node out of reach: a parent key that names no node present, because the
     * row is gone, and parent links that form a cycle, which no key being dangling hides. Only
     * the node with the broken link is moved. Whatever is below it still has a parent that is
     * there, and stays with it — hanging those from the root as well flattened a whole branch
     * for the sake of the one link at its top.
     *
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     */
    protected static function reattachUnreachable(array &$dictionary, int|string|null $parentId): void
    {
        $start = ($parentId ?? '');
        $nodes = [];

        /** @var Model&TreeModel $node */
        foreach (array_merge(...array_values($dictionary)) as $node) {
            $nodes[$node->getKey()] = $node;
        }

        $anchor = ($parentId ?? array_first(($dictionary[$start] ?? []))?->getKey());

        $orphans = array_diff_key($dictionary, $nodes, [$start => true]);
        $pending = array_merge(...array_values($orphans));

        $dictionary = array_diff_key($dictionary, $orphans);
        $lost       = self::dropReachable($nodes, $dictionary, $start);

        while ($pending !== [] || $lost !== []) {
            $node = (array_shift($pending) ?? self::cutCycle($lost, $dictionary));

            // With no root of its own the tree cannot be hung from one, so the first node to be
            // placed becomes it and the rest hang from that. Exactly one root comes out.
            $dictionary[($anchor ?? $start)][] = $node;

            $anchor ??= $node->getKey();

            unset($lost[$node->getKey()]);
            $lost = self::dropReachable($lost, $dictionary, $node->getKey());
        }
    }

    /**
     * The given nodes without the ones that hang, at any depth, from the key.
     *
     * @param array<array-key, Model&TreeModel> $nodes Nodes by their own key
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     *
     * @return array<array-key, Model&TreeModel>
     */
    private static function dropReachable(array $nodes, array $dictionary, int|string $from): array
    {
        $queue = [$from];

        while ($queue !== []) {
            foreach (($dictionary[array_pop($queue)] ?? []) as $node) {
                // Gone from the list already means walked already: the links may loop.
                if (isset($nodes[$node->getKey()])) {
                    unset($nodes[$node->getKey()]);
                    $queue[] = $node->getKey();
                }
            }
        }

        return $nodes;
    }

    /**
     * Takes one node out of a cycle and away from its parent.
     *
     * Following the parents up from anywhere ends in the cycle, because every node left has a
     * parent that is present. The first one met twice is on it, not merely below it.
     *
     * @param non-empty-array<array-key, Model&TreeModel> $lost Nodes by their own key
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     *
     * @return Model&TreeModel
     */
    private static function cutCycle(array $lost, array &$dictionary): Model
    {
        /** @var Model&TreeModel $node */
        $node = array_first($lost);
        $seen = [];

        while (!isset($seen[$node->getKey()])) {
            $seen[$node->getKey()] = true;

            $node = $lost[$node->parentValue()];
        }

        $siblings = &$dictionary[$node->parentValue()];
        $siblings = array_filter($siblings, static fn(Model $sibling) => $sibling !== $node);

        return $node;
    }

    /**
     * Numbers the nodes below `$parentId`, collecting the ones whose columns had to change.
     *
     * @param array<array-key, array<int, Model&TreeModel>> $dictionary Nodes grouped by their parent key
     * @param array<int, Model&TreeModel> $updated
     *
     * @return int The first number left free
     */
    protected static function reorderNodes(
        array &$dictionary,
        array &$updated,
        int|string|null $parentId,
        int $cut,
        int $parentLevel = 0
    ) {
        $level = $parentId === null ? 0 : ($parentLevel + 1);
        $group = ($parentId ?? '');
        $nodes = ($dictionary[$group] ?? []);

        unset($dictionary[$group]);

        /** @var Model&TreeModel $model */
        foreach ($nodes as $model) {
            $lft = $cut;

            $cut = static::reorderNodes($dictionary, $updated, $model->getKey(), ($cut + 1), $level);

            $model
                ->setAttribute((string)$model->leftAttribute(), $lft)
                ->setAttribute((string)$model->rightAttribute(), $cut)
                ->setAttribute((string)$model->parentAttribute(), $parentId)
                ->setAttribute((string)$model->levelAttribute(), $level);

            if ($model->isDirty()) {
                $updated[] = $model;
            }

            ++$cut;
        }

        return $cut;
    }

    /**
     * Shift every bound at or past $cut by $height.
     *
     * @return int The number of updated rows
     *
     * @throws TreeNeedValueException On a multi-tree model, when neither the model nor the query names a tree
     */
    public function makeGap(int $cut, int $height): int
    {
        $left  = (string)$this->model->leftAttribute();
        $right = (string)$this->model->rightAttribute();

        $this->treeCondition();

        // The numbers of one tree mean nothing in another.
        if ($this->model->isMulti()) {
            $tree  = (string)$this->model->treeAttribute();
            $names = array_column($this->query->wheres, 'column');

            if (array_intersect([$tree, $this->qualifyColumn($tree)], $names) === []) {
                throw new TreeNeedValueException();
            }
        }

        $this->where(
            static fn(QueryBuilderV2 $query) => $query->where($left, '>=', $cut)->orWhere($right, '>=', $cut)
        );

        return $this->toBase()->update($this->patch(compact('cut', 'height')));
    }

    protected function patch(array $params): array
    {
        $grammar = $this->query->getGrammar();
        $columns = [];

        foreach ([(string)$this->model->leftAttribute(), (string)$this->model->rightAttribute()] as $col) {
            $columns[$col] = $this->columnPatch($grammar->wrap($col), $params);
        }

        return $columns;
    }

    /**
     * @param array{cut: int, height: int} $params
     */
    protected function columnPatch(mixed $col, array $params): Expression
    {
        $cut = (int)$params['cut'];

        // The sign has to be explicit: an unsigned zero would render as `"lft"0`,
        // which is a syntax error rather than the no-op it is meant to be.
        $height = sprintf('%+d', (int)$params['height']);

        return new Expression("case when $col >= $cut then $col$height else $col end");
    }

    /**
     * @param Model&TreeModel $root
     */
    public function fixSubTree(Model $root): int
    {
        return $this->fixTree($root);
    }
}
