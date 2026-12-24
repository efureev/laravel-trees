<?php

declare(strict_types=1);

namespace Fureev\Trees;

use Closure;
use Fureev\Trees\Config\Helper;
use Fureev\Trees\Config\Operation;
use Fureev\Trees\Exceptions\DeletedNodeHasChildrenException;
use Fureev\Trees\Exceptions\DeleteRootException;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Exceptions\TreeNeedValueException;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Generators\GeneratorTreeIdContract;
use Fureev\Trees\Generators\TreeIdGenerator;
use Fureev\Trees\Strategy\ChildrenHandler;
use Fureev\Trees\Strategy\DeleteStrategy;
use Fureev\Trees\Strategy\MoveChildrenToParent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use Illuminate\Events\Dispatcher;
use Illuminate\Events\NullDispatcher;
use Stringable;
use Throwable;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @mixin QueryBuilderV2<static>
 */
trait UseNestedSet
{
    use WithQueryBuilder;
    use WithRelations;

    protected ?Model $node = null;

    /** The tree the save in progress takes this node to, when that is not the one it is in. */
    protected int|string|null $treeChange = null;

    protected ?Operation $operation = null;

    protected bool $forceSave = false;

    /** Between `saving` and the end of the save. `increment()` fires `updating` outside of one. */
    private bool $isNodeSaving = false;

    /** The pending operation was read off the columns, so it belongs to one attempt to save. */
    private bool $isOperationDerived = false;

    /** The tree a new node was given by the package rather than by the caller. */
    private int|string|null $assignedTreeId = null;

    /** A new node has been given its place, and nobody has made room for it yet. */
    private bool $isPlaceDue = false;

    /** The left bound of that place, or null for a root, which needs no room. */
    private ?int $roomToMake = null;

    /**
     * The parent and the tree as the package left them, to tell whether a listener changed them.
     * Null until the place has been worked out.
     */
    private ?array $settledColumns = null;

    /** An existing node is being saved, and its row is still to be written. */
    private bool $isUpdateDue = false;

    /** The save in progress has a move to make and may find nothing else to write. */
    private bool $isMoveDue = false;

    /** The delete in progress takes the branch. A save by a listener clears the operation, and not this. */
    private bool $isBranchDelete = false;

    /** The delete in progress has yet to hand the children of the node over. */
    private bool $isHandoverDue = false;

    public static function bootUseNestedSet(): void
    {
        static::creating(
        /**
         * @throws NotSupportedException
         * @throws UniqueRootException
         */
            static function ($model) {
                /** @var static $model */
                $model->beforeInsert();
            }
        );

        static::created(
            static function ($model) {
                /** @var static $model */
                $model->afterInsert();
            }
        );

        static::updating(
            static function ($model) {
                /** @var static $model */
                $model->beforeUpdate();
            }
        );

        static::updated(
            static function ($model) {
                /** @var static $model */
                $model->afterUpdate();
            }
        );

        static::saving(
            static function ($model) {
                /** @var static $model */
                $model->beforeSave();
            }
        );

        static::saved(
            static function ($model) {
                /** @var static $model */
                $model->afterSave();
            }
        );

        static::deleting(
            static function ($model) {
                /** @var static $model */
                $model->beforeDelete();
            }
        );

        if (Helper::isModelSoftDeletable(static::class)) {
            static::restoring(
                static function (Model $model) {
                    /** @var static $model */
                    $model->beforeRestore();
                }
            );

            static::restored(
                static function (Model $model) {
                    /** @var static $model */
                    $model->afterRestore();
                }
            );
        }
    }

    public function beforeInsert(): void
    {
        $this->planInsert();

        $this->isPlaceDue     = true;
        $this->settledColumns = $this->placementColumns();
    }

    private function planInsert(): void
    {
        $this->roomToMake = null;
        $this->nodeRefresh();

        if ($this->operation === null) {
            if ($this->parentValue() !== null) {
                $this->markWithParent($this->parentFromColumn());
                $this->isOperationDerived = true;
            } elseif ($this->isMulti() || $this->getAttributeFromArray('_setRoot')) {
                $this->markAsRoot();
            }
        }

        if ($this->operation === Operation::MakeRoot) {
            // A generated tree id is a fresh one. An id the caller picked may be taken, and so
            // may the only tree of a single-tree model; root() asks about exactly that tree.
            if (
                (!$this->isMulti() || $this->treeValue() !== null) &&
                ($exist = $this->root()->first()) !== null
            ) {
                throw new UniqueRootException($exist);
            }

            $this->validateAndSetTreeId();

            $this->setAttribute((string)$this->leftAttribute(), 1);
            $this->setAttribute((string)$this->rightAttribute(), 2);
            $this->setAttribute((string)$this->levelAttribute(), 0);

            return;
        }

        if (!$this->operation?->isRelative()) {
            throw new NotSupportedException(
                null,
                sprintf('Method "%s::insert" is not supported for inserting new nodes.', $this::class)
            );
        }

        $this->validateExisted();
        $this->applyOperationToParentColumn();

        $this->insertNode(...$this->placeByTarget());
    }

    public function beforeUpdate(): void
    {
        // `increment()` announces an update and writes the counter alone, so nothing that rests
        // on the parent column being written may happen here. It waits for the next save.
        if (!$this->isNodeSaving) {
            return;
        }

        // Beside itself is where it is. A root is refused further down: nothing goes beside one.
        if ($this->operation?->isBeside() && $this->node->is($this) && !$this->isRoot()) {
            $this->operation = null;
            $this->node      = null;
        }

        $row = ($this->operation === null || $this->operation === Operation::RestoreSelfOnly)
            ? $this->operationFromColumns()
            : null;

        if ($this->operation === Operation::MakeRoot) {
            $this->prepareMoveAsRoot($row);
        } elseif ($this->operation?->isRelative()) {
            $this->prepareMove($row);
        } elseif ($this->forceSave && parent::getDirty() === []) {
            // The parent column is what a forced save writes, and the one in hand may be old.
            $this->syncNodePosition();
        }

        // Reading the row back may leave nothing to write, when the parent is in it already. The
        // subtree follows the update, so there has to be one.
        $this->isMoveDue = (
            ($this->operation === Operation::MakeRoot || $this->operation?->isRelative()) &&
            parent::getDirty() === []
        );

        $this->settledColumns = $this->placementColumns();
    }

    /**
     * Settle where an existing node is going, before anything is written.
     *
     * @param array<string, mixed>|null $row The row of this node, if both it and the target have just been read
     */
    private function prepareMove(?array $row): void
    {
        $this->validateExisted();

        if ($row === null) {
            $this->refreshNodePositions();
        } else {
            $this->adoptPosition($row);
        }

        $this->applyOperationToParentColumn();

        $beside = $this->operation->isBeside();

        if ($beside && $this->node->isRoot()) {
            throw new UniqueRootException(
                $this->node,
                $this->isMulti()
                    ? 'Can not move a node before/after root.'
                    : 'Can not move a node before/after root. Model must be "MultiTree"'
            );
        }

        if (!$beside && $this->node->is($this)) {
            throw new Exception('Can not move a node when the target node is same.');
        }

        if ($this->node->isChildOf($this)) {
            throw new Exception('Can not move a node when the target node is child.');
        }
    }

    /**
     * Settle where a node promoted to a root is going, before anything is written.
     *
     * @param array<string, mixed>|null $row The row of this node, if it has just been read
     */
    private function prepareMoveAsRoot(?array $row): void
    {
        if (!$this->isMulti()) {
            throw new Exception('Can not move a node as the root when Model is not set to "MultiTree"');
        }

        $treeName  = (string)$this->treeAttribute();
        $requested = $this->isColumnChanged($treeName) ? $this->treeValue() : null;
        $byTree    = $this->isOperationDerived && !$this->isColumnChanged((string)$this->parentAttribute());

        if ($row === null) {
            $row = $this->syncNodePosition();
        } else {
            $this->adoptPosition($row);
        }

        $isRoot = $row[(string)$this->parentAttribute()] === null;

        if ($requested !== null && (string)$requested !== (string)$this->treeValue()) {
            // Back to what the caller asked for, so that the row is written with it, listeners
            // see it, and it is still there to be corrected if the save does not go through.
            $this->setAttribute($treeName, $requested);
            $this->treeChange = $requested;
        }

        if ($byTree && !$isRoot) {
            throw new Exception(
                'Can not change the tree of a node on its own: move it to a node of that tree, or make it a root.'
            );
        }

        if ($this->treeChange === null) {
            if ($isRoot) {
                // A root already, and in no other tree asked for: there is nothing to move, and
                // moving it anyway would hand the whole tree a new id.
                $this->operation = null;

                return;
            }

            $this->treeChange = $this->newTreeId();

            return;
        }

        $exist = $this->newQuery()
            ->byTree($this->treeChange)
            ->whereNull((string)$this->parentAttribute())
            ->first();

        if ($exist !== null) {
            throw new UniqueRootException($exist);
        }
    }

    /**
     * Read a parent or a tree column written by hand as the operation it stands for.
     *
     * Creating a node with a `parent_id` has always placed it under that parent. The same column
     * changed on a node that exists used to be written as it was, with the bounds left inside the
     * old parent.
     *
     * Changed means other than in the row. Eloquent compares with what the model was read with, and
     * that is not the same thing: a listener of `created` or `saved` that saves the node once more
     * finds both columns changed, though they have just been written.
     *
     * @return array<string, mixed>|null The row of this node, if it had to be read
     */
    private function operationFromColumns(): ?array
    {
        $changed = array_filter(
            [
                (string)$this->parentAttribute(),
                (string)$this->treeAttribute(),
            ],
            $this->isColumnChanged(...)
        );

        if ($changed === []) {
            return null;
        }

        [$row]   = $this->storedRows($this);
        $changed = array_filter(
            $changed,
            fn(string $name) => !self::isSameValue($row[$name], $this->getAttributeFromArray($name))
        );

        if ($changed === []) {
            $this->adoptPosition($row);

            return $row;
        }

        if (!in_array((string)$this->parentAttribute(), $changed, true) || $this->parentValue() === null) {
            $this->operation = Operation::MakeRoot;
        } else {
            $this->markWithParent($this->parentFromColumn());
        }

        $this->isOperationDerived = true;

        return $row;
    }

    /**
     * Are two values of a key column the same, whether they come from the database or from a form?
     */
    private static function isSameValue(mixed $one, mixed $other): bool
    {
        $text = static fn(mixed $value) => (is_scalar($value) || $value instanceof Stringable) ? (string)$value : null;

        return $one === $other || ($text($one) !== null && $text($one) === $text($other));
    }

    /**
     * @throws NotSupportedException
     */
    private function parentFromColumn(): Model
    {
        // The query rather than the loaded relation, which may hold the parent the node had.
        $parent = $this->parentWithTrashed()->first();

        if ($parent === null) {
            throw new NotSupportedException(
                null,
                sprintf('Can not place a node under #%s: there is no such node.', $this->parentValue())
            );
        }

        return $parent;
    }

    /**
     * Has the column been given another value since the model was read?
     *
     * Asks Eloquent's own `getDirty()`: the one below also reports the parent column when
     * nothing changed and the save is forced.
     */
    private function isColumnChanged(string $column): bool
    {
        return array_key_exists($column, parent::getDirty());
    }

    public function beforeSave(): void
    {
        // Saved again by a listener that is called ahead of the package's, after an insert that went
        // past the query builder of the package: the row has yet to be placed.
        if ($this->isPlaceDue && $this->exists) {
            $this->afterInsert();
        }

        $this->forgetLastAttempt();

        $this->isNodeSaving = true;
        $this->isUpdateDue  = $this->exists;
        $this->isPlaceDue   = !$this->exists;

        $this->applyOperationToParentColumn();
    }

    /**
     * Drop what a save that did not go through left behind.
     *
     * A listener can call it off and the database can refuse it, and neither is announced. What
     * the caller asked for by name, `appendTo()` and the like, stays for another try. What was
     * read off the columns does not: they are there to be read again, and may say something else.
     */
    private function forgetLastAttempt(): void
    {
        if ($this->isOperationDerived) {
            $this->operation = null;
            $this->node      = null;
            $this->isOperationDerived = false;
        }

        if (!$this->exists) {
            $this->forgetAssignedTree();
        }

        $this->assignedTreeId = null;
        $this->treeChange     = null;
        $this->isPlaceDue     = false;
        $this->isUpdateDue    = false;
        $this->isMoveDue      = false;
        $this->settledColumns = null;
    }

    private function forgetAssignedTree(): void
    {
        if ($this->hasAssignedTree()) {
            unset($this->attributes[(string)$this->treeAttribute()]);
        }

        $this->assignedTreeId = null;
    }

    private function hasAssignedTree(): bool
    {
        return $this->assignedTreeId !== null && (string)$this->treeValue() === (string)$this->assignedTreeId;
    }

    /**
     * What decides where a node goes: the parent and the tree it carries.
     *
     * @return array<int, mixed>
     */
    private function placementColumns(): array
    {
        return array_map(
            fn(string $name) => $this->getAttributeFromArray($name),
            array_filter(
                [
                    (string)$this->parentAttribute(),
                    (string)$this->treeAttribute(),
                ]
            )
        );
    }

    /**
     * The parent column a pending operation leads to.
     *
     * Runs on `saving`, because Eloquent checks isDirty() right after it: without a changed
     * attribute an existing node would be saved as clean, skipping the update and with it
     * afterUpdate(), leaving `makeRoot()->save()` a silent no-op. Runs once more when the target
     * has been read back, since its own parent may have changed in the meantime.
     */
    protected function applyOperationToParentColumn(): void
    {
        if ($this->operation?->isBeside() && $this->node->is($this)) {
            return;
        }

        $parent = (string)$this->parentAttribute();

        match ($this->operation) {
            Operation::MakeRoot     => $this->setAttribute($parent, null),
            Operation::PrependTo,
            Operation::AppendTo     => $this->setAttribute($parent, $this->node->getKey()),
            Operation::InsertBefore,
            Operation::InsertAfter  => $this->setAttribute($parent, $this->node->parentValue()),
            default                 => null,
        };
    }

    /**
     * The left bound the node is headed for, and how many levels below the target it lands.
     *
     * @return array{0: int, 1: int}
     */
    private function placeByTarget(): array
    {
        $to = match ($this->operation) {
            Operation::PrependTo    => ($this->node->leftValue() + 1),
            Operation::AppendTo     => $this->node->rightValue(),
            Operation::InsertBefore => $this->node->leftValue(),
            Operation::InsertAfter  => ($this->node->rightValue() + 1),
        };

        // By position, not by name: both go to methods a model may override with names of its own.
        return [
            $to,
            ($this->operation->isBeside() ? 0 : 1),
        ];
    }

    public function afterInsert(): void
    {
        if ($this->isPlaceDue) {
            $this->placeInsertedRow();
        }

        $this->forgetOperation();
    }

    /**
     * A pending operation has to be consumed by exactly one save().
     *
     * The write of the row clears it, but there has to be a write for that. A save that finds
     * nothing dirty — say makeRoot() on a node that is already a root — left the operation armed,
     * and the next, entirely unrelated save executed it. `saved` fires on that path too, so this
     * is the last word either way; by the time it runs, the real work has been done.
     */
    public function afterSave(): void
    {
        $this->forgetOperation();

        $this->forceSave    = false;
        $this->isNodeSaving = false;
        $this->isUpdateDue  = false;
        $this->isMoveDue    = false;
    }

    public function afterUpdate(): void
    {
        // `increment()` announces an update as well, and an operation that waits is not for it.
        if ($this->isNodeSaving) {
            $this->afterSave();
        }
    }

    /**
     * Take the subtree to where the row of this node has just been written to.
     */
    private function followTheRow(): void
    {
        $isHeard = $this->isHeardByOthers('updating');

        if ($this->operation === Operation::MakeRoot) {
            if ($isHeard) {
                $this->syncNodeBounds();
            }

            $this->moveNodeAsRoot();
        } elseif ($this->operation?->isRelative()) {
            if ($isHeard) {
                $this->refreshNodePositions();
            }

            $this->moveNode(...$this->placeByTarget());
        }

        $this->forgetOperation();
    }

    /**
     * The pending operation is carried out.
     */
    private function forgetOperation(): void
    {
        $this->operation      = null;
        $this->node           = null;
        $this->treeChange     = null;
        $this->assignedTreeId = null;
        $this->isOperationDerived = false;
    }

    public function beforeDelete(): void
    {
        // What a save that was refused has left behind is not for the row to be marked with.
        $this->isUpdateDue = false;

        $this->orKeepTheRow($this->checkDelete(...));

        $this->isHandoverDue = !$this->isBranchDelete;
    }

    /**
     * Run a step of a delete that may refuse it by throwing.
     *
     * Eloquent lowers the flag of `forceDelete()` once the delete is over, which it never is after
     * an exception: the next plain `delete()` of the object took the row for good.
     */
    private function orKeepTheRow(Closure $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            if ($this->isSoftDelete()) {
                $this->forceDeleting = false;
            }

            throw $e;
        }
    }

    private function checkDelete(): void
    {
        // Fresh data first: both checks below and the bound arithmetic in afterDelete() read it.
        // It used to be fetched afterwards, which left the checks working off a stale model.
        //
        // Relations go before that: refresh() reloads every one that happens to be loaded, a
        // query apiece, and linkNodes() leaves `children` — plus `parent` on request — set on
        // every node it walks, so a node taken from toTree() paid for reloads nobody reads.
        // isLeaf() is the only reader left, and only for a soft-deleting model; it queries on
        // its own when the relation is absent.
        $this->unsetRelations();
        $this->refresh();

        if (!$this->isBranchDelete && $this->isRoot()) {
            $this->onDeletingRootNode();
        }

        // isLeaf() answers from the bounds alone unless the model soft-deletes, and this branch
        // has already ruled that out, so no query is needed to learn whether children exist.
        // onDeletingRootNode() above keeps counting on purpose: a trashed child keeps its bounds,
        // so for a soft-deleting model the two questions have different answers.
        if (!$this->isSoftDelete() && !$this->isLeaf()) {
            $this->onDeletingNodeHasChildren();
        }
    }

    /**
     * Called by the query builder to delete the row of this node.
     *
     * The children are handed over here and not in the listener of the package: that one runs
     * ahead of those the application registers, and an observer that called the delete off found
     * the children lifted out of a node that stayed. The gap is closed here for the opposite
     * reason: a listener that runs ahead of the package's may write to the tree. No method of
     * Eloquent's marks the spot that a model could not have an override of its own for.
     *
     * @param Builder<Model> $query
     * @param Closure(): mixed $delete
     */
    public function aroundDeleteStatement(Builder $query, Closure $delete): mixed
    {
        if (
            $this->isBranchDelete ||
            self::isQuiet() ||
            !$this->rowWillBeRemoved() ||
            !$this->isQueryOfThisRow($query)
        ) {
            return $delete();
        }

        if (!$this->isHandoverDue) {
            // Some query of the application's, which goes past the tree.
            if (!$this->isQueryOfThisRow($query, true)) {
                return $delete();
            }

            // A listener ahead of the package's answered with something other than null, which keeps
            // the event from the ones after it.
            $this->beforeDelete();
        }

        $this->isHandoverDue = false;

        $this->orKeepTheRow($this->handOverChildren(...));

        $result = $delete();

        // The row did not meet a condition the model has added, and still takes up its room.
        if ($result !== 0) {
            $this->afterDelete();
        }

        return $result;
    }

    /**
     * Give the children of a node that is about to go to the configured handler.
     *
     * Before the row goes, not after. The handler used to run from afterDelete(), so a handler
     * that refuses by throwing announced it once the node was already gone and its children
     * stranded. Running it here also means the node is still there to be turned into a leaf,
     * which is what leaves the tree valid at every step.
     */
    private function handOverChildren(): void
    {
        if ($this->isHeardByOthers('deleting')) {
            $this->syncNodePosition();
        }

        // By the bounds rather than by isLeaf(), which counts the living children alone on a
        // soft-deleting model: a trashed child is lifted too, or it is left with no parent.
        if (($this->rightValue() - $this->leftValue()) === 1) {
            return;
        }

        // A trashed root is purged with its tree, one node after another, and has no parent to
        // hand anything to.
        if ($this->isRoot() && $this->isSoftDelete() && $this->getAttribute($this->getDeletedAtColumn()) !== null) {
            return;
        }

        $handler = static::resolveChildrenHandler($this->getTreeConfig()->childrenHandlerOnDelete);
        $handler->handle($this);

        // The default one leaves the bounds of this node right. Any other may have moved the
        // children through models of their own.
        if ($this->exists) {
            if ($handler::class !== MoveChildrenToParent::class) {
                $this->syncNodePosition();
            }

            return;
        }

        // Or it took the whole branch and the room was closed with it. A span of nothing keeps
        // afterDelete() from closing it twice.
        $right = (string)$this->rightAttribute();
        $this->adoptColumn($right, [$right => ($this->leftValue() - 1)]);
    }

    /**
     * Is this delete going to take the row away, rather than mark it?
     */
    protected function rowWillBeRemoved(): bool
    {
        return !$this->isSoftDelete() || $this->isForceDeleting();
    }

    /**
     * If deleted node has children - these will be moved children to parent node of deleted node
     */
    public function afterDelete(): void
    {
        $left  = $this->leftValue();
        $right = $this->rightValue();

        // The children were lifted before the row went, so this node is a leaf by now whatever
        // it held, and a whole-subtree delete took everything below it. One expression covers
        // both: close the span the node itself occupied.
        $this->shift(($right + 1), null, ($left - $right - 1));

        $this->operation = null;
        $this->node      = null;
    }

    protected function onDeletingRootNode(): void
    {
        if ($this->children()->count() > 0) {
            throw new DeletedNodeHasChildrenException($this);
        }

        if (!$this->isMulti()) {
            throw new DeleteRootException($this);
        }
    }


    /**
     * Called when a node that still has children is being deleted.
     *
     * Empty on purpose: the package re-parents the children rather than refusing. Override it
     * on the model to refuse instead — throwing from here aborts the delete. The configurable
     * `ChildrenHandler` strategy covers the same ground without subclassing.
     */
    protected function onDeletingNodeHasChildren(): void
    {
    }

    protected static function resolveDeleterWithChildren(string $value): DeleteStrategy
    {
        $remover = Helper::instance($value);
        if (!$remover instanceof DeleteStrategy) {
            throw new Exception('Invalid Delete Strategy for `deleteWithChildren`');
        }

        return $remover;
    }

    protected static function resolveChildrenHandler(string $value): ChildrenHandler
    {
        $remover = Helper::instance($value);
        if (!$remover instanceof ChildrenHandler) {
            throw new Exception('Invalid ChildrenHandler for `delete`');
        }

        return $remover;
    }

    public function deleteWithChildren(bool $forceDelete = true): mixed
    {
        $this->operation      = Operation::DeleteAll;
        $this->isBranchDelete = true;

        if ($this->isSoftDelete()) {
            $this->forceDeleting = $forceDelete;
        }

        // Lowered in `finally`, like the flag in forceSave(). A vetoed delete left the operation
        // raised, and so did a soft one: the next plain delete of the same object took itself for
        // a whole-subtree delete and left the children pointing at a row that was gone.
        try {
            if ($this->fireModelEvent('deleting') === false) {
                return false;
            }

            // The branch goes by its bounds. A listener that has deleted the children one by one
            // leaves the old ones reaching over the nodes that follow.
            if ($this->isHeardByOthers('deleting')) {
                $this->syncNodePosition();
            }

            $remover = static::resolveDeleterWithChildren($this->getTreeConfig()->deleterWithChildren);
            $result  = $remover->handle($this, $forceDelete);

            // The strategy works through a query, so the model has to be told what became of it.
            if ($this->rowWillBeRemoved()) {
                $this->exists = false;
                $this->afterDelete();
            } else {
                // A strategy of the application's own may have removed the row regardless.
                $this->exists = $this->syncDeletedAt();
            }

            $this->fireModelEvent('deleted', false);

            return $result;
        } finally {
            $this->operation      = null;
            $this->node           = null;
            $this->isBranchDelete = false;

            if ($this->isSoftDelete()) {
                $this->forceDeleting = false;
            }
        }
    }

    /**
     * Delete everything below this node and close the room it used.
     *
     * Only deleting the rows left the node as wide as the subtree it no longer had: `isLeaf()`
     * read `false` off the bounds with no children to show for it, and the vacated numbers were
     * never reclaimed — a node appended afterwards opened a gap of its own and left the empty
     * pair inside the parent for good.
     *
     * One shift closes it. The node's own right bound is the first thing at or past the cut, so
     * it collapses to `left + 1` and everything after it moves up by the same width.
     */
    public function removeDescendants(): void
    {
        // The bounds decide which rows go, so they have to be the current ones.
        $this->syncNodePosition();

        $left  = $this->leftValue();
        $right = $this->rightValue();

        // On a soft-deleting model the living ones alone: a node trashed earlier keeps the moment it
        // was, or `restoreWithDescendants($since)` brings it back with the rest.
        $this->newScopedQuery()->descendantsQuery()->delete();

        $width = ($right - $left - 1);

        // A soft-deleting model keeps the rows, and a trashed node keeps its place in the tree,
        // so the room is still occupied. Same rule as `afterDelete()`, which does not shift for
        // a soft delete either.
        if ($width === 0 || $this->isSoftDelete()) {
            return;
        }

        $this->shift($right, null, -$width);

        // The row is right; make the model in hand agree with it, without a query and without
        // leaving it dirty.
        $rightName = (string)$this->rightAttribute();

        $this->setAttribute($rightName, ($left + 1));
        $this->syncOriginalAttribute($rightName);

        if ($this->relationLoaded('children')) {
            $this->setRelation('children', $this->newCollection());
        }
    }

    /**
     * Is this model configured with a tree column?
     *
     * A property of the class, not of the row: the tree builder is static, so every instance
     * answers the same. It used to answer about the node a pending operation targeted, which
     * gave the same answer for two nodes of one class and the wrong one for a single-tree model
     * being appended to a multi-tree one.
     */
    public function isMulti(): bool
    {
        return $this->getTreeConfig()->isMulti();
    }

    public function makeRoot(): static
    {
        return $this->planOperation(Operation::MakeRoot);
    }

    /**
     * Note down what the next save has to do.
     */
    private function planOperation(Operation $operation, ?Model $node = null): static
    {
        $this->operation = $operation;
        $this->node      = $node;
        $this->isOperationDerived = false;

        return $this;
    }

    public function saveAsRoot(): bool
    {
        if ($this->exists && $this->isRoot()) {
            return $this->save();
        }

        return $this->makeRoot()->save();
    }

    public function up(): bool
    {
        $prev = $this->nearestSibling(true);

        return $prev !== null && $this->insertBefore($prev)->forceSave();
    }

    public function down(): bool
    {
        $next = $this->nearestSibling(false);

        return $next !== null && $this->insertAfter($next)->forceSave();
    }

    /**
     * The closest sibling on one side, by where this node's row is now.
     *
     * The parent, the tree and the bound are read inside the query rather than taken from the
     * model: a list loaded once and reordered node by node is out of date after the first step.
     * And the closest one, not the one that borders this node: a trashed sibling in between keeps
     * its bounds, which used to make the node look like the last in its row.
     */
    private function nearestSibling(bool $before): ?static
    {
        $left   = (string)$this->leftAttribute();
        $parent = (string)$this->parentAttribute();
        $stored = fn(string $column) => $this->newQueryWithoutScopes()->whereKey($this->getKey())->select($column);

        $siblings = $this->newQuery()
            ->where($parent, $stored($parent))
            ->where($left, $before ? '<' : '>', $stored($left));

        if ($this->isMulti()) {
            $tree = (string)$this->treeAttribute();
            $siblings->where($tree, $stored($tree));
        }

        return $siblings
            ->defaultOrder($before ? SORT_DESC : SORT_ASC)
            ->first();
    }

    /**
     * Save even when nothing changed.
     *
     * A positioning call sets no attribute, so an unchanged model is skipped by `save()`;
     * raising this flag makes `getDirty()` report the parent column and the save go through.
     *
     * The flag is lowered in `finally`, so it lives exactly as long as the one save it was
     * raised for. Clearing it on the `saved` event alone was not enough: a listener vetoing
     * `saving` makes `save()` return before any of ours runs, and the flag stayed raised on the
     * model for good — every later plain `save()` then wrote whether or not anything changed.
     */
    public function forceSave(): bool
    {
        $this->forceSave = true;

        try {
            return $this->save();
        } finally {
            $this->forceSave = false;
        }
    }

    public function isForceSaving(): bool
    {
        return $this->forceSave;
    }

    #[\Override]
    public function getDirty(): array
    {
        $dirty = parent::getDirty();

        if (!$dirty && ($this->forceSave || $this->isMoveDue)) {
            $dirty[(string)$this->parentAttribute()] = $this->parentValue();
        }

        return $dirty;
    }

    protected function validateAndSetTreeId(): void
    {
        if ($this->isMulti() && $this->treeValue() === null) {
            $this->assignedTreeId = $this->newTreeId();
            $this->setTree($this->assignedTreeId);
        }
    }

    /**
     * @throws TreeNeedValueException When the model has no generator and the id has to be given
     */
    private function newTreeId(): string|int
    {
        if ($this->treeIdGenerator() === null) {
            throw new TreeNeedValueException();
        }

        return $this->generateTreeId();
    }

    protected function treeIdGenerator(): ?string
    {
        return TreeIdGenerator::class;
    }

    protected function generateTreeId(): string|int
    {
        $generator = Helper::instance($this->treeIdGenerator(), $this->treeAttribute());
        if ($generator instanceof GeneratorTreeIdContract) {
            return $generator->generateId($this);
        }

        throw new Exception('Invalid Generator');
    }

    public function setTree(string|int $treeId): static
    {
        if (!$this->isMulti()) {
            throw new Exception('Model does not implement MultiTree');
        }

        $this->setAttribute((string)$this->treeAttribute(), $treeId);

        return $this;
    }

    protected function nodeRefresh(): void
    {
        if ($this->node?->exists) {
            $this->node->refresh();
        }
    }

    /**
     * Is anybody but the package listening to one of these events?
     *
     * What was read ahead of a listener is read again after it: it may have added, moved or deleted
     * nodes, and while it was busy so may another process. Without one there is nothing between
     * the read and the write, and the statement is saved.
     */
    private function isHeardByOthers(string ...$events): bool
    {
        $dispatcher = static::getEventDispatcher();

        return array_any(
            $events,
            fn(string $event) => isset($this->dispatchesEvents[$event])
                || !$dispatcher instanceof Dispatcher
                || count($dispatcher->getListeners("eloquent.$event: " . static::class)) > 1
        );
    }

    /**
     * Is the write in progress one nobody is told about, the package included?
     */
    private static function isQuiet(): bool
    {
        $dispatcher = static::getEventDispatcher();

        return $dispatcher === null || $dispatcher instanceof NullDispatcher;
    }

    /**
     * Does the query go for the row of this node the way Eloquent does when it saves or deletes it?
     *
     * @param Builder<Model> $query
     * @param bool $isAlone Whether it has to do so on no other condition, such as the version of the
     * row that a model with an optimistic lock adds
     */
    private function isQueryOfThisRow(Builder $query, bool $isAlone = false): bool
    {
        $wheres = $query->getQuery()->wheres;
        $own    = $this->setKeysForSaveQuery($this->newModelQuery())->getQuery()->wheres;

        return $this->exists &&
            (!$isAlone || count($wheres) === count($own)) &&
            array_all($own, static fn(array $where) => in_array($where, $wheres));
    }

    /**
     * Read back the row of this node and of the node it is being placed against.
     *
     * Any write to a tree renumbers rows that models already in memory know nothing about. The
     * target was always read back; the node being moved was not, and moving it by the bounds it
     * was loaded with scattered the tree. One statement covers both.
     */
    protected function refreshNodePositions(): void
    {
        $rows = $this->storedRows($this, $this->node);

        if ($this->node !== $this) {
            $this->node->setRawAttributes($rows[1], true);
        }

        $this->adoptPosition($rows[0]);
    }

    /**
     * Read back where this node is now.
     *
     * @return array<string, mixed> The whole row as it is stored
     */
    protected function syncNodePosition(): array
    {
        [$row] = $this->storedRows($this);

        $this->adoptPosition($row);

        return $row;
    }

    /**
     * Read back the bounds and the level, and leave the tree alone: the row of a node on its way
     * to be a root names the tree it is going to, and the move needs the one it comes from.
     */
    private function syncNodeBounds(): void
    {
        [$row] = $this->storedRows($this);

        foreach ([$this->leftAttribute(), $this->rightAttribute(), $this->levelAttribute()] as $column) {
            $this->adoptColumn((string)$column, $row);
        }
    }

    /**
     * Take the bounds, the level and the tree from the row.
     *
     * The parent as well, unless the model carries a new one that is still to be written. What
     * the column held is taken from the row even then: a parent that changed elsewhere made the
     * new one look like no change at all, and the bounds moved without it.
     *
     * @param array<string, mixed> $row
     */
    private function adoptPosition(array $row): void
    {
        $parent = (string)$this->parentAttribute();

        if (
            $this->operation === Operation::MakeRoot ||
            $this->operation?->isRelative() ||
            $this->isColumnChanged($parent)
        ) {
            $this->original[$parent] = $row[$parent];
        } else {
            $this->adoptColumn($parent, $row);
        }

        $columns = [
            $this->leftAttribute(),
            $this->rightAttribute(),
            $this->levelAttribute(),
            $this->treeAttribute(),
        ];

        foreach (array_filter($columns) as $column) {
            $this->adoptColumn((string)$column, $row);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function adoptColumn(string $column, array $row): void
    {
        $this->attributes[$column] = $row[$column];
        $this->syncOriginalAttribute($column);
    }

    /**
     * Learn whether the row is trashed, after a query rather than the model decided it.
     *
     * @return bool Is there a row at all?
     */
    private function syncDeletedAt(): bool
    {
        $row = $this->newQueryWithoutScopes()->whereKey($this->getKey())->toBase()->useWritePdo()->first();

        if ($row === null) {
            return false;
        }

        $this->adoptColumn($this->getDeletedAtColumn(), (array)$row);

        return true;
    }

    /**
     * Follow the row to where a move has just taken it, without asking for it.
     */
    private function adoptMovedPosition(int $left, int $level, int|string|null $tree): void
    {
        $position = [
            (string)$this->leftAttribute()  => $left,
            (string)$this->rightAttribute() => ($left + $this->rightValue() - $this->leftValue()),
            (string)$this->levelAttribute() => $level,
        ];

        if ($this->isMulti()) {
            $position[(string)$this->treeAttribute()] = $tree;
        }

        foreach (array_keys($position) as $column) {
            $this->adoptColumn($column, $position);
        }
    }

    /**
     * The rows of the given nodes as the database has them, in the order asked for.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws ModelNotFoundException When a row is gone
     */
    private function storedRows(Model ...$nodes): array
    {
        $keyName = $this->getKeyName();
        $keys    = array_map(static fn(Model $node) => $node->getKey(), $nodes);

        $rows = $this->newQueryWithoutScopes()
            ->whereKey($keys)
            ->toBase()
            ->useWritePdo()
            ->get()
            ->keyBy($keyName);

        return array_map(
            // PostgreSQL returns a UUID in lower case however it was written.
            static fn($key) => (array)($rows[$key]
                ?? $rows[strtolower((string)$key)]
                ?? throw new ModelNotFoundException()->setModel(static::class, [$key])),
            $keys
        );
    }

    protected function markAsRoot(): void
    {
        $this->operation = Operation::MakeRoot;
        unset($this->attributes['_setRoot']);
    }

    protected function markWithParent(Model $model): void
    {
        $this->operation = Operation::AppendTo;
        $this->node      = $model;
    }

    protected function validateExisted(): void
    {
        if (!$this->node->exists) {
            throw new Exception('Can not manipulate a node when the target node is a new record.');
        }
    }

    /**
     * Allows insert a new node before all children nodes in the target node
     *
     * @example `$model->prependTo($modelRoot)->save();`
     */
    public function prependTo(Model $node): static
    {
        return $this->planOperation(Operation::PrependTo, $node);
    }

    /**
     * Allows insert a new node after all children nodes in the target node
     *
     * @example `$model->appendTo($modelRoot)->save();`
     */
    public function appendTo(Model $node): static
    {
        return $this->planOperation(Operation::AppendTo, $node);
    }

    /**
     * Allows insert a new node before the target node (on the same level)
     */
    public function insertBefore(Model $node): static
    {
        return $this->planOperation(Operation::InsertBefore, $node);
    }

    /**
     * Allows insert a new node after the target node (on the same level)
     */
    public function insertAfter(Model $node): static
    {
        return $this->planOperation(Operation::InsertAfter, $node);
    }

    /**
     * @param int $to Left attribute
     *
     * @throws UniqueRootException
     */
    protected function insertNode(int $to, int $depth = 0): void
    {
        if ($depth === 0 && $this->node->isRoot()) {
            throw new UniqueRootException($this->node, 'Can not insert a node before/after root.');
        }

        $this->setAttribute((string)$this->leftAttribute(), $to);
        $this->setAttribute((string)$this->rightAttribute(), ($to + 1));
        $this->setAttribute((string)$this->levelAttribute(), ($this->node->levelValue() + $depth));

        if ($this->isMulti()) {
            $this->setAttribute((string)$this->treeAttribute(), $this->node->treeValue());
            $this->assignedTreeId = $this->node->treeValue();
        }

        $this->roomToMake = $to;
    }

    /**
     * Called by the query builder to insert the row of this node.
     *
     * Every listener has agreed by now, and none has been told that the row is there: whatever the
     * tree needs is done in between, wherever the listeners of the application are registered.
     *
     * @param array<array-key, mixed> $values
     * @param Closure(array<array-key, mixed>): mixed $insert
     */
    public function aroundInsertStatement(array $values, Closure $insert): mixed
    {
        $left = (string)$this->leftAttribute();

        // Some other row, inserted by a listener through a query of this node.
        if (!$this->isPlaceDue || ($values[$left] ?? null) !== $this->getAttributeFromArray($left)) {
            return $insert($values);
        }

        $this->confirmPlace();
        $this->isPlaceDue = false;

        if ($this->roomToMake !== null) {
            $this->shift($this->roomToMake, null, 2);
        }

        $result = $insert(array_replace($values, $this->positionColumns()));

        $this->forgetOperation();

        return $result;
    }

    /**
     * Called by the query builder to update the row of this node.
     *
     * @param Builder<Model> $query
     * @param array<array-key, mixed> $values
     * @param Closure(array<array-key, mixed>): mixed $update
     */
    public function aroundUpdateStatement(Builder $query, array $values, Closure $update): mixed
    {
        // The values tell the save from a query of the application's for the same row.
        if (
            !$this->isUpdateDue ||
            self::isQuiet() ||
            $values !== $this->getDirty() ||
            !$this->isQueryOfThisRow($query)
        ) {
            return $update($values);
        }

        // Null when the place has not been worked out at all, for the reason given in confirmPlace().
        if ($this->placementColumns() !== $this->settledColumns) {
            // A listener that ran after the package's has the last word on the parent.
            if ($this->settledColumns !== null && $this->placementColumns()[0] !== $this->settledColumns[0]) {
                $this->operation = null;
                $this->node      = null;
            }

            $this->treeChange = null;
            $this->beforeUpdate();

            $values = array_replace(
                $values,
                array_intersect_key($this->positionColumns(), ($values + $this->getDirty()))
            );
        }

        $this->isUpdateDue = false;

        $original = array_intersect_key($this->original, $values);
        $result   = $update($values);

        // The row did not meet a condition the model has added, and is where it was.
        if ($result === 0 && !$this->isQueryOfThisRow($query, true)) {
            return $result;
        }

        $this->followTheRow();

        // The row is read back on the way, and Eloquent has yet to tell its listeners what changed.
        $this->original = array_replace($this->original, $original);

        return $result;
    }

    /**
     * Work the place of a new node out again, if a listener may have changed what it rests on.
     */
    private function confirmPlace(): void
    {
        // Not worked out at all: a listener ahead of the package's answered with something other
        // than null, which keeps the event from the ones after it.
        if ($this->settledColumns === null) {
            $this->planInsert();

            return;
        }

        if (!$this->isHeardByOthers('creating')) {
            return;
        }

        if ($this->placementColumns()[0] !== $this->settledColumns[0] || $this->isOperationDerived) {
            // The parent column has the last word, whoever wrote it.
            $this->operation = null;
            $this->node      = null;
        } elseif ($this->operation === Operation::MakeRoot && $this->hasAssignedTree() && !$this->root()->exists()) {
            // Listeners may have passed the id on, so it stays unless it has been taken.
            return;
        }

        $this->forgetAssignedTree();
        $this->planInsert();
    }

    /**
     * Make room for a row that is in the table already.
     *
     * `saveOrIgnore()` writes past the query builder of the package, and so does a model that has
     * its inserts return columns. The row lies on top of its neighbours until they are moved.
     */
    private function placeInsertedRow(): void
    {
        $this->isPlaceDue = false;

        $written = $this->positionColumns();

        if ($this->operation !== Operation::MakeRoot || $this->placementColumns()[0] !== $this->settledColumns[0]) {
            $this->confirmPlace();
        }

        if ($this->roomToMake !== null) {
            $this->shiftBounds($this->roomToMake, null, 2, $this->treeValue(), $this->getKey());
        }

        if ($this->positionColumns() !== $written) {
            $this->newQueryWithoutScopes()
                ->whereKey($this->getKey())
                ->toBase()
                ->update($this->positionColumns());
        }
    }

    /**
     * The tree columns of this node as they are to be written.
     *
     * @return array<string, mixed>
     */
    private function positionColumns(): array
    {
        return array_intersect_key($this->attributes, array_flip($this->getTreeConfig()->columnsNames()));
    }

    public function beforeRestore(): void
    {
        $this->operation = Operation::RestoreSelfOnly;
    }

    public function afterRestore(): void
    {
        $this->operation  = null;
        $this->node       = null;
        $this->treeChange = null;
    }

    /// *********************
    ///
    /// Restore block: start
    ///
    protected static ?Closure $customRestoreWithDescendantsFn = null;
    protected static ?Closure $customRestoreWithParentsFn     = null;

    public function restoreWithParents(?string $deletedAt = null): mixed
    {
        if ($this->fireModelEvent('restoring') === false) {
            return false;
        }

        // The bounds pick the rows to bring back, so they have to be the current ones.
        $this->syncNodePosition();

        $result = static::getCustomRestoreWithParentsFn($this, $deletedAt);

        $this->exists = true;
        $this->syncDeletedAt();

        $this->fireModelEvent('restored', false);

        return $result;
    }

    protected static function getCustomRestoreWithParentsFn(Model $model, ?string $deletedAt = null): mixed
    {
        if ($fn = static::$customRestoreWithParentsFn) {
            return $fn($model, $deletedAt);
        }

        return static::restoreParents($model, $deletedAt);
    }

    /**
     * Restore the descendants.
     *
     * @param Model|static|SoftDeletes $model
     */
    protected static function restoreParents(Model $model, ?string $deletedAt = null): string|int|null
    {
        $query = $model->newNestedSetQuery()
            ->parents(null, true);

        if ($deletedAt) {
            $query->where($model->getDeletedAtColumn(), '>=', $deletedAt);
        }

        $result = $query->restore();

        return $result ? $model->getKey() : null;
    }

    public function restoreWithDescendants(?string $deletedAt = null): mixed
    {
        if ($this->fireModelEvent('restoring') === false) {
            return false;
        }

        // The bounds pick the rows to bring back, so they have to be the current ones.
        $this->syncNodePosition();

        $result = static::getCustomRestoreWithDescendantsFn($this, $deletedAt);

        $this->exists = true;
        $this->syncDeletedAt();

        $this->fireModelEvent('restored', false);

        return $result;
    }

    protected static function getCustomRestoreWithDescendantsFn(Model $model, ?string $deletedAt = null): mixed
    {
        if ($fn = static::$customRestoreWithDescendantsFn) {
            return $fn($model, $deletedAt);
        }

        return static::restoreDescendants($model, $deletedAt);
    }

    /**
     * @param Model|static|SoftDeletes $model
     */
    protected static function restoreDescendants(Model $model, ?string $deletedAt = null): string|int|null
    {
        $query = $model->newNestedSetQuery()
            ->descendantsQuery(null, true);

        if ($deletedAt) {
            $query->where($model->getDeletedAtColumn(), '>=', $deletedAt);
        }

        $result = $query->restore();

        return $result ? $model->getKey() : null;
    }

    ///
    /// Restore block: finish
    ///
    /// *********************

    /**
     * Shift the bounds that fall into [$from, $to] (or from $from onwards) by $delta.
     */
    protected function shift(int $from, ?int $to, int $delta, int|string|null $tree = null): void
    {
        $this->shiftBounds($from, $to, $delta, $tree);
    }

    /**
     * @param int|string|null $except The key of a row that stays where it is
     */
    private function shiftBounds(
        int $from,
        ?int $to,
        int $delta,
        int|string|null $tree,
        int|string|null $except = null
    ): void {
        if ($delta === 0 || ($to !== null && $to < $from)) {
            return;
        }

        if ($tree === null && $this->isMulti()) {
            $tree = $this->treeValue();
        }

        $left  = (string)$this->leftAttribute();
        $right = (string)$this->rightAttribute();

        // newQuery(), not query(): the latter is Model's static factory, so it builds a fresh
        // instance on the default connection and the shift would rewrite bounds in the wrong
        // database whenever the node lives on another one.
        $query = $this->newQuery();

        if ($this->isMulti()) {
            $query->where((string)$this->treeAttribute(), $tree);
        }

        if ($this->isSoftDelete()) {
            // A trashed node keeps its place in the tree, so its bounds move along.
            $query->withTrashed();
        }

        if ($except !== null) {
            $query->whereKeyNot($except);
        }

        // A row may need only one of its two bounds shifted, so rows are picked by either
        // bound and each column re-checks its own range in the SET clause. One statement
        // instead of one per column: a row with both bounds in range used to be written twice.
        $query->where(
            static function (QueryBuilderV2 $inner) use ($left, $right, $from, $to) {
                if ($to === null) {
                    $inner->where($left, '>=', $from)->orWhere($right, '>=', $from);

                    return;
                }

                $inner->whereBetween($left, [$from, $to])->orWhereBetween($right, [$from, $to]);
            }
        );

        $query->update(
            [
                $left  => $this->shiftExpression($left, $from, $to, $delta),
                $right => $this->shiftExpression($right, $from, $to, $delta),
            ]
        );
    }

    /**
     * `case when <column is in range> then <column> + <delta> else <column> end`
     */
    private function shiftExpression(string $column, int $from, ?int $to, int $delta): Expression
    {
        $col   = $this->wrapColumn($column);
        $range = ($to === null) ? "$col >= $from" : "$col between $from and $to";

        // Parenthesised so a negative delta reads as `"lft" + (-2)`.
        return new Expression("case when $range then $col + ($delta) else $col end");
    }

    /**
     * Quote a column for raw SQL. PostgreSQL folds unquoted identifiers to lower case, while
     * the schema builder creates them quoted, so a name like `leftBound` only resolves when
     * it goes through the grammar.
     */
    private function wrapColumn(string $column): string
    {
        return $this->getConnection()->getQueryGrammar()->wrap($column);
    }

    /**
     * `"column" + (delta)`
     */
    private function shiftedColumn(string $column, int $delta): Expression
    {
        return new Expression($this->wrapColumn($column) . ' + (' . $delta . ')');
    }

    protected function moveNode(int $to, int $depth = 0): void
    {
        $left  = $this->leftValue();
        $right = $this->rightValue();
        $depth = ($this->levelValue() - $this->node->levelValue() - $depth);

        if (!$this->isMulti() || $this->treeValue() === $this->node->treeValue()) {
            // same root
            $wrappedLevel = $this->wrapColumn((string)$this->levelAttribute());

            $this->newNestedSetQuery()
                ->descendantsQuery(null, true)
                ->update(
                    [
                        (string)$this->levelAttribute() => new Expression("-$wrappedLevel + ($depth)"),
                    ]
                );

            $delta = ($right - $left + 1);

            if ($left >= $to) {
                $this->shift($to, ($left - 1), $delta);
                $delta = ($to - $left);
            } else {
                $this->shift(($right + 1), ($to - 1), -$delta);
                $delta = ($to - $right - 1);
            }

            $this->newNestedSetQuery()
                ->descendantsQuery(null, true)
                ->where((string)$this->levelAttribute(), '<', 0)
                ->update(
                    [
                        (string)$this->leftAttribute()  => $this->shiftedColumn(
                            (string)$this->leftAttribute(),
                            $delta
                        ),
                        (string)$this->rightAttribute() => $this->shiftedColumn(
                            (string)$this->rightAttribute(),
                            $delta
                        ),
                        (string)$this->levelAttribute() => new Expression("-$wrappedLevel"),
                    ]
                );

            $this->adoptMovedPosition(($left + $delta), ($this->levelValue() - $depth), $this->treeValue());
        } else {
            // move from other root
            $tree  = $this->node->treeValue();
            $delta = ($right - $left + 1);

            $this->shift($to, null, $delta, $tree);

            $deltaMove = ($to - $left);

            $this->newNestedSetQuery()
                ->descendantsQuery(null, true)
                ->update(
                    [
                        (string)$this->leftAttribute()  => $this->shiftedColumn(
                            (string)$this->leftAttribute(),
                            $deltaMove
                        ),
                        (string)$this->rightAttribute() => $this->shiftedColumn(
                            (string)$this->rightAttribute(),
                            $deltaMove
                        ),
                        (string)$this->levelAttribute() => $this->shiftedColumn(
                            (string)$this->levelAttribute(),
                            -$depth
                        ),
                        (string)$this->treeAttribute()  => $tree,
                    ]
                );

            $this->shift(($right + 1), null, -$delta);

            $this->adoptMovedPosition($to, ($this->levelValue() - $depth), $tree);
        }
    }

    protected function moveNodeAsRoot(): void
    {
        $leftName  = (string)$this->leftAttribute();
        $rightName = (string)$this->rightAttribute();
        $levelName = (string)$this->levelAttribute();
        $treeName  = (string)$this->treeAttribute();

        $left  = $this->leftValue();
        $right = $this->rightValue();
        $from  = $this->getRawOriginal($treeName);

        // The row of this node by its key: a tree id the caller asked for is in it by now, while
        // everything below is still in the tree it is leaving.
        $this->newNestedSetQuery()
            ->where(
                fn(QueryBuilderV2 $query) => $query
                    ->whereKey($this->getKey())
                    ->orWhere(
                        static fn(QueryBuilderV2 $inner) => $inner
                            ->where($treeName, $from)
                            ->whereBetween($leftName, [$left, $right])
                    )
            )
            ->update(
                [
                    $leftName  => $this->shiftedColumn($leftName, (1 - $left)),
                    $rightName => $this->shiftedColumn($rightName, (1 - $left)),
                    $levelName => $this->shiftedColumn($levelName, -$this->levelValue()),
                    $treeName  => $this->treeChange,
                ]
            );

        $this->shift(($right + 1), null, ($left - $right - 1), $from);

        $this->adoptMovedPosition(1, 0, $this->treeChange);
    }

    /**
     * Lift this node's children into its parent, and stay behind as a leaf.
     *
     * The children move out of this node's span and take the place directly after it, so the
     * tree keeps exactly the width it had — nothing outside the node moves at all.
     *
     * It used to shift them the other way, by one to the left, which is only right while the
     * node is on its way out and something else is about to close the two bounds it occupied.
     * Called on a node that stays, it left a child sharing a bound with its former parent.
     */
    public function moveChildrenToParent(): void
    {
        $parentKey = $this->syncNodePosition()[(string)$this->parentAttribute()];

        if ($parentKey === null) {
            // Checked before anything is written. The descendants used to be shifted first, so
            // a root reached the dereference below with the tree already renumbered and was
            // left broken by the failure.
            throw new Exception(
                'Can not move children to the parent: node #' . $this->getKey() . ' has none.'
            );
        }

        $left  = $this->leftValue();
        $right = $this->rightValue();

        if (($right - $left) === 1) {
            return;
        }

        $leftName  = (string)$this->leftAttribute();
        $rightName = (string)$this->rightAttribute();

        // withTrashed, through newNestedSetQuery(): a trashed descendant keeps its place in the
        // tree, so it has to travel with the rest or be left behind inside a span that moved.
        $this->newNestedSetQuery()
            ->descendantsQuery()
            ->update(
                [
                    $leftName                       => $this->shiftedColumn($leftName, 1),
                    $rightName                      => $this->shiftedColumn($rightName, 1),
                    (string)$this->levelAttribute() => $this->shiftedColumn(
                        (string)$this->levelAttribute(),
                        -1
                    ),
                ]
            );

        // By parent, not by level. Matching on the level rewrote the parent of every node in the
        // tree that happened to sit there — deleting a node two levels down handed its cousins
        // to its own parent, and the bounds said otherwise.
        $this->newNestedSetQuery()
            ->where((string)$this->parentAttribute(), $this->getKey())
            ->update([(string)$this->parentAttribute() => $parentKey]);

        $this->newNestedSetQuery()
            ->whereKey($this->getKey())
            ->update([$rightName => ($left + 1)]);

        $this->setAttribute($rightName, ($left + 1));
        $this->syncOriginalAttribute($rightName);

        if ($this->relationLoaded('children')) {
            $this->setRelation('children', $this->newCollection());
        }
    }

    public function trace(): array
    {
        return [
            'left'  => $this->leftValue(),
            'right' => $this->rightValue(),
            'level' => $this->levelValue(),
            'tech'  => [
                'forceSave' => $this->forceSave,
                'operation' => $this->operation,
                'node'      => $this->node?->getKey(),
            ],
        ];
    }
}
