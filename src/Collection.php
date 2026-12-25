<?php

declare(strict_types=1);

namespace Fureev\Trees;

use Fureev\Trees\Config\Helper;
use Fureev\Trees\Contracts\TreeModel;
use Fureev\Trees\Exceptions\Exception;
use Illuminate\Database\Eloquent\Collection as BaseCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-consistent-constructor
 *
 * @template TKey of array-key
 * @template TModel of Model&TreeModel
 *
 * @extends BaseCollection<TKey, TModel>
 */
class Collection extends BaseCollection
{
    /**
     * The items as they were when they were linked. Any other set of them has to be linked anew.
     *
     * @var array<array-key, mixed>|null
     */
    private ?array $linkedItems = null;

    private bool $hasLinkedParents = false;

    private bool $handledToTree = false;

    private int $totalCount = 0;

    /**
     * Returns all root nodes (nodes without a parent).
     *
     * @return static<TKey, TModel>
     */
    public function getRoots(): static
    {
        return $this->filter(static fn(Model $item) => /** @var UseTree $item */ $item->parentValue() === null);
    }

    public function totalCount(): int
    {
        return $this->totalCount;
    }

    protected function setToTree(int $count): static
    {
        $this->handledToTree = true;
        $this->totalCount    = $count;

        return $this;
    }

    /**
     * Checks if the collection is empty or has already been processed.
     *
     * @return bool True if the collection can skip further processing
     */
    private function shouldSkipProcessing(bool $checkTreeHandled = false): bool
    {
        return $this->isEmpty() || ($checkTreeHandled && $this->handledToTree);
    }

    /**
     * Validates that the first model in the collection is a tree node.
     *
     * @throws Exception When the model is not a tree node
     * @return Model&TreeModel
     */
    private function validateTreeNode(): Model
    {
        /** @var Model $model */
        $model = $this->first();
        if (!Helper::isTreeNode($model)) {
            throw new Exception('Model should be a Tree Node');
        }

        return $model;
    }


    /**
     * Compare a parent key with the requested one, ignoring int/string representation.
     *
     * parentValue() is cast to the model key type, while $fromNode arrives raw from the
     * caller, so 5 and "5" are the same key. null stays strict: only a root matches a
     * null $fromNode, and 0 or "0" must never be confused with it.
     */
    private static function isSameKey(int|string|null $parentKey, int|string|null $requested): bool
    {
        if ($parentKey === null || $requested === null) {
            return $parentKey === $requested;
        }

        return (string)$parentKey === (string)$requested;
    }

    /**
     * Build a tree from a list of nodes. Each node will have its children relation set.
     *
     * @param Model|string|int|null $fromNode Starting node key or instance (null for all roots)
     * @param bool $setParentRelations Whether to set parent relations on children
     *
     * @return static<TKey, TModel> Collection with tree structure
     */
    public function toTree(Model|string|int|null $fromNode = null, bool $setParentRelations = false): static
    {
        if ($this->shouldSkipProcessing(true)) {
            return $this;
        }

        $this->validateTreeNode();
        $this->linkNodes($setParentRelations);

        $items = [];

        if ($fromNode instanceof Model) {
            $fromNode = $fromNode->getKey();
        }

        /** @var Model&TreeModel $node */
        foreach ($this->items as $node) {
            if (self::isSameKey($node->parentValue(), $fromNode)) {
                $items[] = $node;
            }
        }

        return (new static($items))->setToTree($this->count());
    }


    /**
     * Fill parent and children relationships for every node in the collection.
     *
     * @param bool $setParentRelations Whether to set parent relations on children
     *
     * @return static<TKey, TModel>
     * @throws Exception When a model is not a tree node
     */
    public function linkNodes(bool $setParentRelations = true): static
    {
        $isLinked = $this->linkedItems === $this->items && ($this->hasLinkedParents || !$setParentRelations);

        if ($isLinked || $this->isEmpty()) {
            return $this;
        }

        $firstModel = $this->validateTreeNode();

        // The column name, not the Attribute object: groupBy() checks a non-string argument for
        // is_callable() before treating it as a key, and a string skips that branch entirely.
        $groupedByParent = $this->groupBy((string)$firstModel->parentAttribute());

        /** @var Model&TreeModel $node */
        foreach ($this->items as $node) {
            // Set parent relation
            if ($node->parentValue() === null) {
                $node->setRelation('parent', null);
            }

            // Set children relation
            $childNodes = $groupedByParent->get($node->getKey(), []);
            $node->setRelation('children', static::make($childNodes));

            // Set parent relation on children if requested
            if ($setParentRelations) {
                /** @var Model&TreeModel $child */
                foreach ($childNodes as $child) {
                    $child->setRelation('parent', $node);
                }
            }
        }

        $this->linkedItems      = $this->items;
        $this->hasLinkedParents = $setParentRelations;

        return $this;
    }


    /**
     * Add missing intermediate nodes to the collection.
     */
    public function fillMissingIntermediateNodes(): void
    {
        if ($this->isEmpty()) {
            return;
        }

        $firstModel = $this->validateTreeNode();
        $keyName    = $firstModel->getKeyName();

        $existingNodeIds = $this->pluck($keyName, $keyName)->all();

        /** @var array<int, Model&TreeModel> $orphans */
        $orphans = [];

        /** @var Model&TreeModel $node */
        foreach ($this->items as $node) {
            if (!$node instanceof Model || $node->isRoot() || isset($existingNodeIds[$node->parentValue()])) {
                continue;
            }

            $orphans[] = $node;
        }

        if (!$orphans) {
            return;
        }

        $left  = (string)$firstModel->leftAttribute();
        $right = (string)$firstModel->rightAttribute();

        // Every node asks the same shape of question — which rows enclose my bounds — so the
        // whole collection folds into one OR group instead of a query per node.
        // Built statement by statement rather than chained: Laravel types where() with a
        // closure as a query builder, which loses defaultOrder().
        /** @var QueryBuilderV2 $query */
        $query = $firstModel->newQuery();
        $query->whereNotIn($keyName, $existingNodeIds);
        $query->where(
            static function (QueryBuilderV2 $query) use ($orphans, $left, $right) {
                foreach ($orphans as $orphan) {
                    $query->orWhere(
                        static function (QueryBuilderV2 $inner) use ($orphan, $left, $right) {
                            $inner
                                ->where($left, '<', $orphan->leftValue())
                                ->where($right, '>', $orphan->rightValue());

                            // treeCondition() speaks for one model only, and the orphans
                            // may well sit in different trees.
                            if ($orphan->isMulti() && ($tree = $orphan->treeValue()) !== null) {
                                $inner->where((string)$orphan->treeAttribute(), $tree);
                            }
                        }
                    );
                }
            }
        );
        $query->defaultOrder();

        /** @var Collection $missingParents */
        $missingParents = $query->get();

        $this->items = array_merge($this->items, $missingParents->all());
    }

    /**
     * Builds a breadcrumb path to a specific node.
     *
     * @param Model|string|int|null $fromNode The target node
     *
     * @return static<TKey, TModel>
     */
    public function toBreadcrumbs(Model|string|int|null $fromNode = null): static
    {
        $this->fillMissingIntermediateNodes();

        return $this->toTree($fromNode);
    }
}
