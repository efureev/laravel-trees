<?php

declare(strict_types=1);

namespace Fureev\Trees;

use Fureev\Trees\Contracts\TreeModel;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\QueryBuilder\Fixing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Expression;

/**
 * @template TModel of Model&TreeModel
 *
 * @extends Builder<TModel>
 *
 * @property TModel $model
 *
 * @method Collection<int, TModel> get($columns = ['*'])
 * @method Collection<int, TModel> all($columns = ['*'])
 */
class QueryBuilderV2 extends Builder
{
    use Fixing;

    /**
     * The five below are Eloquent's own. The model does its part of the work around the statement
     * for its row: after every listener has agreed to it, and before any is told that it is done.
     *
     * @param array<array-key, mixed> $values
     *
     * @return bool
     */
    public function insert(array $values)
    {
        return $this->model->aroundInsertStatement($values, $this->toBase()->insert(...));
    }

    /**
     * @param array<array-key, mixed> $values
     * @param string|null $sequence
     *
     * @return int|string
     */
    public function insertGetId(array $values, $sequence = null)
    {
        return $this->model->aroundInsertStatement(
            $values,
            fn(array $values) => $this->toBase()->insertGetId($values, $sequence)
        );
    }

    #[\Override]
    public function update(array $values)
    {
        return $this->model->aroundUpdateStatement($this, $values, parent::update(...));
    }

    #[\Override]
    public function delete()
    {
        return $this->model->aroundDeleteStatement($this, parent::delete(...));
    }

    #[\Override]
    public function forceDelete()
    {
        return $this->model->aroundDeleteStatement($this, parent::forceDelete(...));
    }

    public function treeCondition(): static
    {
        if ($this->model->isMulti() && ($val = $this->model->treeValue()) !== null) {
            $this->query->where((string)$this->model->treeAttribute(), $val);
        }

        return $this;
    }

    /**
     * Scope limits query to select just root node.
     */
    public function root(): static
    {
        $this
            ->treeCondition()
            ->whereNull((string)$this->model->parentAttribute());

        return $this;
    }


    /**
     * Exclude root node from the result.
     */
    public function notRoot(): static
    {
        $this
            ->treeCondition()
            ->whereNotNull((string)$this->model->parentAttribute());

        return $this;
    }

    /**
     * Ancestors of this query's model, root first.
     *
     * Ends with `defaultOrder()`, so any ordering already on the query is replaced by `lft`.
     */
    public function parents(?int $level = null, bool $andSelf = false): static
    {
        $condition = [
            [
                (string)$this->model->leftAttribute(),
                $andSelf ? '<=' : '<',
                $this->model->leftValue(),
            ],
            [
                (string)$this->model->rightAttribute(),
                $andSelf ? '>=' : '>',
                $this->model->rightValue(),
            ],
        ];

        if ($level !== null) {
            $condition[] = [
                (string)$this->model->levelAttribute(),
                '>=',
                $level,
            ];
        }

        return $this
            ->where($condition)
            ->treeCondition()
            ->defaultOrder();
    }

    /**
     * Ancestors of a node identified by its key, root first, without loading that node first.
     *
     * Ends with `defaultOrder()`, so any ordering already on the query is replaced by `lft`.
     */
    public function parentsByModelId(string|int $modelId, ?int $level = null, bool $andSelf = false): static
    {
        $left  = (string)$this->model->leftAttribute();
        $right = (string)$this->model->rightAttribute();

        // Subqueries rather than a join, which would leave the caller's own conditions with two
        // tables to choose their columns from.
        $target = fn(string $column) => $this->model->newNestedSetQuery()->whereKey($modelId)->select($column);

        $this
            ->where($this->columnWithTbl($left), $andSelf ? '<=' : '<', $target($left))
            ->where($this->columnWithTbl($right), $andSelf ? '>=' : '>', $target($right));

        if ($this->model->isMulti()) {
            $tree = (string)$this->model->treeAttribute();
            $this->where($this->columnWithTbl($tree), '=', $target($tree));
        }

        if ($level !== null) {
            $this->where($this->columnWithTbl((string)$this->model->levelAttribute()), '>=', $level);
        }

        // Next to a join the keys of the other table would pass for those of the nodes.
        if ($this->query->columns === null) {
            $this->select($this->columnWithTbl('*'));
        }

        return $this->defaultOrder();
    }

    /**
     * Get all descendants
     *
     * @param int|null $level Level of descendants
     * @param bool $andSelf apply this node into a select
     * @param bool $backOrder Order of a select
     */
    public function descendantsQuery(?int $level = null, bool $andSelf = false, bool $backOrder = false): static
    {
        $attribute = $backOrder
            ? (string)$this->model->rightAttribute()
            : (string)$this->model->leftAttribute();

        $condition = [
            [
                $attribute,
                $andSelf ? '>=' : '>',
                $this->model->leftValue(),
            ],
            [
                $attribute,
                $andSelf ? '<=' : '<',
                $this->model->rightValue(),
            ],
        ];

        if ($level !== null) {
            $condition[] = [
                (string)$this->model->levelAttribute(),
                '<=',
                ($this->model->levelValue() + $level),
            ];
        }

        return $this
            ->where($condition)
            ->treeCondition()
            ->orderBy($attribute, $backOrder ? 'desc' : 'asc');
    }

    /**
     * Get all descendants (query version)
     *
     * @param string|int|Model $id
     * @param string $boolean
     * @param bool $not
     * @param bool $andSelf
     *
     * @phpstan-param (Model&TreeModel)|string|int $id
     */
    public function whereDescendantOf(
        Model|string|int $id,
        string $boolean = 'and',
        bool $not = false,
        bool $andSelf = false
    ): static {
        $data = $this->model->getNodeBounds($id);

        // Don't include the node
        if (!$andSelf) {
            ++$data[0];
        }

        return $this->whereNodeBetween($data, $boolean, $not);
    }

    /**
     * Ends with `defaultOrder()`, so any ordering already on the query is replaced by `lft`.
     *
     * @phpstan-param Model&TreeModel $model
     */
    public function whereAncestorOf(Model $model, string $boolean = 'and'): static
    {
        $condition = [
            [
                (string)$model->leftAttribute(),
                '<',
                $model->leftValue(),
            ],
            [
                (string)$model->rightAttribute(),
                '>',
                $model->rightValue(),
            ],
        ];

        // The tree of the node asked about, not of this query's model: on a query started from
        // the class that one is blank, and bounds alone match a node in every tree.
        if ($model->isMulti() && ($treeId = $model->treeValue()) !== null) {
            $condition[] = [
                (string)$model->treeAttribute(),
                '=',
                $treeId,
            ];
        }

        // A closure rather than the array itself: Laravel joins the parts of an array condition
        // by the same boolean it joins the whole with.
        $this->where(static fn(self $query) => $query->where($condition), null, null, $boolean);

        return $this->defaultOrder();
    }

    public function prev(): static
    {
        return $this
            ->where((string)$this->model->rightAttribute(), '=', ($this->model->leftValue() - 1))
            ->treeCondition();
    }

    /**
     * Get query for nodes before current node in reversed order.
     */
    public function prevNodes(): static
    {
        return $this
            ->where((string)$this->model->leftAttribute(), '<', $this->model->leftValue())
            ->treeCondition();
    }

    public function next(): static
    {
        return $this
            ->where((string)$this->model->leftAttribute(), '=', ($this->model->rightValue() + 1))
            ->treeCondition();
    }

    /**
     * Get query for nodes after current node.
     */
    public function nextNodes(): static
    {
        return $this
            ->where((string)$this->model->leftAttribute(), '>', $this->model->leftValue())
            ->treeCondition();
    }

    /**
     * Get query for the sibling that borders the node on the left. A trashed one is a sibling too.
     */
    public function prevSibling(): static
    {
        return $this->prev()
            ->where((string)$this->model->parentAttribute(), $this->model->parentValue());
    }

    /**
     * Get query for siblings before the node.
     */
    public function prevSiblings(): static
    {
        return $this
            ->prevNodes()
            ->where((string)$this->model->parentAttribute(), '=', $this->model->parentValue());
    }

    /**
     * Get query for the sibling that borders the node on the right. A trashed one is a sibling too.
     */
    public function nextSibling(): static
    {
        return $this->next()
            ->where((string)$this->model->parentAttribute(), $this->model->parentValue());
    }

    /**
     * Paging by key goes by the order of the keys. The one by `lft` that the relations and the
     * tree queries bring along ranked above it, and nodes were skipped or came twice.
     *
     * @param int $perPage
     * @param int|string|null $lastId
     * @param string $column
     */
    public function forPageAfterId($perPage = 15, $lastId = 0, $column = 'id'): static
    {
        $this->dropTreeOrder();
        $this->query->forPageAfterId($perPage, $lastId, $column);

        return $this;
    }

    /**
     * @param int $perPage
     * @param int|string|null $lastId
     * @param string $column
     */
    public function forPageBeforeId($perPage = 15, $lastId = 0, $column = 'id'): static
    {
        $this->dropTreeOrder();
        $this->query->forPageBeforeId($perPage, $lastId, $column);

        return $this;
    }

    private function dropTreeOrder(): void
    {
        $names = [
            (string)$this->model->leftAttribute(),
            (string)$this->model->rightAttribute(),
        ];
        $names = array_merge($names, array_map($this->columnWithTbl(...), $names));

        $this->query->orders = array_filter(
            ($this->query->orders ?? []),
            static fn(array $order) => !in_array(($order['column'] ?? null), $names, true)
        );
    }

    /**
     * Get query for siblings after the node.
     */
    public function nextSiblings(): static
    {
        return $this
            ->nextNodes()
            ->where((string)$this->model->parentAttribute(), '=', $this->model->parentValue());
    }

    public function siblings(): static
    {
        return $this
            ->siblingsAndSelf()
            ->where($this->model->getKeyName(), '<>', $this->model->getKey());
    }

    public function siblingsAndSelf(): static
    {
        return $this
            ->where((string)$this->model->parentAttribute(), '=', $this->model->parentValue());
    }

    public function leaves(?int $level = null): static
    {
        return $this
            ->descendantsQuery($level)
            ->leaf();
    }

    public function leaf(): static
    {
        return $this
            ->where(
                (string)$this->model->leftAttribute(),
                '=',
                new Expression($this->query->getGrammar()->wrap((string)$this->model->rightAttribute()) . ' - 1')
            )
            ->treeCondition();
    }

    /**
     * Order by `lft`, replacing whatever ordering the query already carried.
     *
     * Replacing it by hand used to mean clearing `orders` and nothing else, which left the
     * bindings of a raw ordering behind with no placeholder to fill: every binding after them
     * shifted by one. `reorder()` drops the clause, its bindings, and the union ordering
     * together.
     *
     * Call `reorder()` yourself before this if your own ordering has to be the primary key —
     * an ordering added afterwards ranks below `lft`, which is unique within a tree and so
     * never leaves a tie to break.
     *
     * @param int $dir SORT_ASC|SORT_DESC
     */
    public function defaultOrder(int $dir = SORT_ASC): static
    {
        $this->query->reorder(
            $this->columnWithTbl((string)$this->model->leftAttribute()),
            $dir === SORT_ASC ? 'asc' : 'desc'
        );

        return $this;
    }


    /**
     * The node's tree columns as a positional array: left, right, level, parent, and the tree
     * value last on a multi-tree model. The order is the configured one, the same one
     * `getBounds()` uses — callers read this by index.
     *
     * Built from the column list rather than from the row: `array_values()` on the fetched row
     * would take whichever order the driver returned the columns in, which happens to match on
     * PostgreSQL and is nowhere guaranteed.
     *
     * An id that matches nothing yields an empty array unless `$required` says otherwise.
     *
     * @return array<int, int|string|null>
     */
    public function getPlainNodeData(string|int $id, bool $required = false): array
    {
        $data = $this->getNodeData($id, $required);

        if ($data === []) {
            return [];
        }

        return array_map(
            static fn(string $column) => ($data[$column] ?? null),
            $this->model->getTreeConfig()->columnsNames()
        );
    }


    /**
     * Get node's `left offset` and `right offset`, `level`, `parent_id`, `tree` tree values.
     *
     * @return array<string, int|string|null>
     */
    public function getNodeData(string|int $id, bool $required = false): array
    {
        $query = $this->toBase();
        $query->where($this->model->getKeyName(), '=', $id);

        $columns = $this->model->getTreeConfig()->columnsNames();

        $data = $query->first($columns);
        if (!$data && $required) {
            throw new ModelNotFoundException("Model [$id] not found");
        }

        return (array)$data;
    }

    /**
     * Add node selection statement between specified range.
     *
     * Takes a bounds array as `getNodeBounds()` builds it: left first, right second, and on a
     * multi-tree model the tree value last.
     *
     * @param (string|int)[] $values
     */
    public function whereNodeBetween(array $values, string $boolean = 'and', bool $not = false): static
    {
        [
            $left,
            $right,
        ] = $values;

        $this->query
            ->whereBetween(
                $this->columnWithTbl((string)$this->model->leftAttribute()),
                [
                    $left,
                    $right,
                ],
                $boolean,
                $not
            );

        if ($this->model->isMulti()) {
            // The tree value is read off the end. A pair of bounds and nothing else would hand
            // the right bound over as a tree id and filter by nonsense.
            if (count($values) < 3) {
                throw new Exception(
                    'Can not select between nodes: the bounds array must carry the tree value last.'
                );
            }

            $this->query->where($this->columnWithTbl((string)$this->model->treeAttribute()), array_last($values));
        }

        return $this;
    }

    public function applyNestedSetScope(?string $table = null): static
    {
        return $this->model->applyNestedSetScope($this, $table);
    }

    public function byTree(int|string $treeId): static
    {
        if ($this->model->isMulti()) {
            $this->query->where((string)$this->model->treeAttribute(), $treeId);
        }

        return $this;
    }


    /**
     * Returns items from level 0 to level <= $level
     */
    public function toLevel(?int $level): static
    {
        if ($level !== null) {
            $this->query->where((string)$this->model->levelAttribute(), '<=', $level);
        }

        return $this;
    }

    public function byLevel(?int $level): static
    {
        if ($level !== null) {
            $this->query->where((string)$this->model->levelAttribute(), $level);
        }

        return $this;
    }

    public function byParent(int|string|Model|null $parent): static
    {
        if ($parent !== null) {
            $key = $parent instanceof Model ? $parent->getKey() : $parent;

            $this->treeCondition()
                ->where((string)$this->model->parentAttribute(), $key);
        }

        return $this;
    }


    /**
     * Get wrapped column names
     */
    public function wrappedColumns(): array
    {
        return array_map($this->query->getGrammar()->wrap(...), $this->model->getTreeConfig()->columnsNames());
    }

    /**
     * Get a wrapped table name
     */
    public function wrappedTable(): string
    {
        return $this->query->getGrammar()->wrapTable($this->getQuery()->from);
    }

    /**
     * Get a wrapped KeyName
     */
    public function wrappedKey(): string
    {
        return $this->query->getGrammar()->wrap($this->model->getKeyName());
    }

    protected function columnWithTbl(string $column): string
    {
        return $this->model->getTable() . '.' . $column;
    }
}
