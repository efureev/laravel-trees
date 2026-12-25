# Managing Nodes

Moving, promoting and deleting. Everything here goes through the model — a query-level write
skips the bookkeeping and breaks the tree.

## Moving a node

The same four methods that place a new node also move an existing one. The subtree travels with
it:

```php
$node->appendTo($newParent)->save();     // last child of the new parent
$node->prependTo($newParent)->save();    // first child
$node->insertBefore($sibling)->save();   // directly before a sibling
$node->insertAfter($sibling)->save();    // directly after
```

> [!IMPORTANT]
> To reorder nodes **under the parent they have**, save with `forceSave()`:
> `$node->insertBefore($sibling)->forceSave()`. Such a move changes no attribute of the model, so
> `save()` finds nothing to write and the node stays where it is. `up()` and `down()` take care of
> it themselves.
>
> The parent that counts is the one the object remembers. If another object has moved the node since
> this one was read, `appendTo()` its former parent writes nothing either: `refresh()` it first, or
> use `forceSave()`, which reads the row.

On a multi-tree model the target may live in another tree; the whole subtree changes tree with
it. See [Creating Nodes](./CreatingNodes.md) for what each method means.

The node and the target are both read back before anything is written, so it does not matter that
an earlier move shifted the bounds the two objects hold in memory.

Some targets are refused, because no tree could come out of them: the node itself, one of its own
descendants, and — for `insertBefore()` and `insertAfter()` — a root, which has no siblings. Placing a
node beside itself leaves it where it is.

### By changing the parent column

Assigning `parent_id` does the same as `appendTo()`. This is what a form that edits the parent as
an ordinary field runs into:

```php
$node->update(['parent_id' => $newParent->getKey()]);   // last child of the new parent
$node->update(['parent_id' => null]);                   // a root, on a multi-tree model
```

A `parent_id` that names no node raises `NotSupportedException`. When a save is refused or vetoed,
the move goes with it: the next save looks at the column again. A move asked for by name, with
`appendTo()` and the like, stays pending until a save goes through.

A `creating` or `updating` listener may set `parent_id` as well, on a new node or on one that is
there. It has the last word, over an `appendTo()` too.

## Reordering among siblings

```php
$node->up();     // swap with the previous sibling
$node->down();   // swap with the next sibling
```

Both return `false` when there is no sibling in that direction, and do nothing. A trashed sibling
does not count: the node steps over it.

## Promote a node to a root

An existing node can become the root of its own tree. The subtree comes along, and the gap left
behind is closed.

```php
$node->makeRoot()->save();
$node->saveAsRoot();               // the same
$node->setTree(42)->makeRoot()->save();   // into a tree you choose
```

The node ends up with `lft = 1`, `lvl = 0` and no parent. The tree you choose has to be empty: if it
has a root already, `UniqueRootException` is raised and nothing is written.

On a node that is a root already, `makeRoot()` changes nothing, and `setTree(42)->save()` moves the
whole tree to the new id. On any other node `setTree()` works only together with `makeRoot()`.

> [!WARNING]
> This is a multi-tree operation. On a single tree it raises *"Can not move a node as the root
> when Model is not set to MultiTree"* — a single tree has room for one root only.

## Deleting

```php
$node->delete();
```

By default the children are pulled up one level and the gap is closed.

```
before                  after deleting B
root                    root
├── A                   ├── A
└── B                   ├── C     ← pulled up
    └── C               └── D
└── D
```

To take the subtree with it:

```php
$node->deleteWithChildren();        // removes the rows
$node->deleteWithChildren(false);   // soft delete, for models using SoftDeletes
```

> [!WARNING]
> Never delete through a query. `Category::query()->whereKey($id)->delete()` removes the row
> without closing the gap, and a later correct delete cannot repair it — see
> [Limitations](./Limitations.md#never-delete-through-a-query).

Related helpers:

| Method | Does |
|---|---|
| `removeDescendants()` | delete the subtree, keep the node — the room it used is given back |
| `moveChildrenToParent()` | lift the children into the parent, keep the node as a leaf |

## Changing what a delete does

Both halves of the delete behaviour are replaceable strategies, set on the builder.

| Point | Default | Interface |
|---|---|---|
| children of a deleted node | `MoveChildrenToParent` | `ChildrenHandler` |
| `deleteWithChildren()` | `DeleteWithChildren` | `DeleteStrategy` |

A model that refuses to delete a node with children rather than re-parenting them:

```php
use Fureev\Trees\Exceptions\DeletedNodeHasChildrenException;
use Fureev\Trees\Strategy\ChildrenHandler;
use Illuminate\Database\Eloquent\Model;

class RefuseToOrphanChildren implements ChildrenHandler
{
    public function handle(Model $model): void
    {
        throw new DeletedNodeHasChildrenException($model);
    }
}
```

Register it on the model, inside `buildTree()`:

```php
protected static function buildTree(): Builder
{
    return Builder::default()
        ->setChildrenHandlerOnDelete(RefuseToOrphanChildren::class);
}
```

The handler runs only when the node actually has children; leaves delete as usual. It may move or
delete them through their own models.

It runs once every `deleting` listener has agreed to the delete, right before the row goes. A
listener may call the delete off, and finds the children where they have always been, no matter where
it is registered: in `booting()`, in `booted()` or in an observer.

```php
protected static function booted(): void
{
    static::deleting(static function (self $node) {
        if ($node->is_protected) {
            return false;
        }
    });
}
```

Return `false` or nothing. Any other value keeps the event from the listeners after it — and
`fn($node) => $node->slug = Str::slug($node->title)` returns one. The package does its work regardless,
with one exception: a `saving` listener registered before the package's, in `booting()` or in a trait
named before `UseTree`, that returns a value leaves a move undone when nothing else about the node has
changed.

A listener may also save the node it is called for: to note who deleted it, or to give a new node a
slug made of its key. The node stays where it was put.

## Deleting a root

A single tree refuses — `DeleteRootException`. In a multi-tree model a root can be deleted once
it has no children; with children it raises `DeletedNodeHasChildrenException`.

## What it costs

| Operation | Statements |
|---|---|
| Move inside a tree | 5 |
| Move to another tree | 5 |
| Delete a leaf | 3 |
| `up()` / `down()` | 6 |

Every one of them also shifts the bounds of the nodes positioned after the change. See
[Performance](./Performance.md).

> [!WARNING]
> The package opens no transaction. A move that fails halfway leaves the tree inconsistent —
> wrap writes yourself.

## Soft deletes

Deleting behaves differently on a model using `SoftDeletes`: the node keeps its place and its
bounds, and the children are not moved. See [Soft Deletes](./SoftDeletes.md).

## Related

- [Moving](./use-cases/Moving.md) and [Deleting](./use-cases/Deleting.md), case by case
- [Events](./Events.md) — what a listener may do
- [Creating Nodes](./CreatingNodes.md) — the positioning methods in detail
- [Limitations](./Limitations.md) — transactions, concurrency, query-level writes
- [Troubleshooting](./Troubleshooting.md) — when a tree has gone wrong
