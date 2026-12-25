# Events

> **The package works by the events of the model.** It has none of its own: a node is saved and deleted like any
> other model, and your listeners and observers are called as you know them.

The examples on this page start from this tree. The variables are its nodes, just read: `$phones` is "Phones".

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## Which events are fired

| Operation | Events, in this order |
|---|---|
| a new node, wherever it goes | `saving`, `creating`, `created`, `saved` |
| a move: `appendTo()` and the like, `parent_id`, `makeRoot()`, `up()`, `down()` | `saving`, `updating`, `updated`, `saved` |
| `delete()`, `forceDelete()` | `deleting`, `deleted` |
| `deleteWithChildren()` | `deleting`, `deleted`, once |
| `restore()` | `restoring`, `saving`, `updating`, `updated`, `saved`, `restored` |
| `restoreWithParents()`, `restoreWithDescendants()` | `restoring`, `restored`, once |
| `moveChildrenToParent()`, `removeDescendants()`, `fixTree()` and the other repairs | none |

They are fired **for the node you work with, and for no other**. Nodes that are renumbered to make room, children
that are handed over to another parent, and everything inside a branch that is moved or deleted change without an
event:

```php
$heard = [];

foreach (['saving', 'creating', 'created', 'updating', 'updated', 'saved', 'deleting', 'deleted'] as $event) {
    Category::$event(static function (Category $node) use (&$heard, $event) {
        $heard[] = "$event $node->title";
    });
}

$phones->appendTo($audio)->save();
$heard;   // => ['saving Phones', 'updating Phones', 'updated Phones', 'saved Phones']

$heard = [];
$phones->deleteWithChildren();
$heard;   // => ['deleting Phones', 'deleted Phones']
```

When every node of a branch has to be heard of, delete them one by one:
[a delete that cascades through the models](./use-cases/OwnModels.md#k10-a-delete-that-cascades-through-the-models).

## How to tell a move

By the parent column. In `updating` it is dirty, in `updated` and `saved` it has changed:

```php
$moves = [];

Category::updating(static function (Category $node) use (&$moves) {
    $moves[] = $node->isDirty('parent_id') ? 'is moving' : 'stays';
});

Category::updated(static function (Category $node) use (&$moves) {
    $moves[] = $node->wasChanged('parent_id') ? 'has moved' : 'has stayed';
});

$phones->appendTo($audio)->save();
$phones->update(['title' => 'Smartphones']);

$moves;   // => ['is moving', 'has moved', 'stays', 'has stayed']
```

A move under the same parent, by `forceSave()`, `up()` or `down()`, does not change that column. It fires the same
events.

## When the tree is ready

| In | The tree |
|---|---|
| `saving`, `creating`, `updating` | is as it was. The node has its new `parent_id`, and its bounds may still change |
| `created` | has the node in its place |
| `updated` | has the node in its place, with everything below it |
| `deleting` | is as it was, children included |
| `deleted` | is closed up, and the children are with their new parent |

What is worked out from the tree, a path or a counter of the ancestors, belongs into `created`, `updated` and
`deleted`:

```php
Category::updated(static function (Category $node) use (&$path) {
    $path = $node->ancestors()->pluck('title')->push($node->title)->implode(' / ');
});

$phones->appendTo($audio)->save();

$path;   // => 'Catalogue / Audio / Phones'
```

Such a path is out of date for every node **below** the one that was moved. Refresh those as well:
`$node->descendants()->get()`.

## What a listener returns

| Returns | Means |
|---|---|
| nothing, or `null` | go on |
| `false` from `saving`, `creating`, `updating`, `deleting`, `restoring` | call it off. The tree is not touched |
| anything else | go on, but **do not call the listeners after this one**. That is how Laravel does it |

> [!WARNING]
> An arrow function returns what it computes. `static fn($node) => $node->slug = Str::slug($node->title)` answers
> with a string, and the listeners after it are not called. Write a function with a body.

The package does its work whatever a listener returns, with one exception: a `saving` listener ahead of the
package's that answers with a value leaves a move undone when nothing else about the node has changed.

An exception calls the write off like `false` does, and reaches the caller.

## What a listener may do

All of this is covered by tests, one by one and in combination:

| A listener may | See |
|---|---|
| call the write off | [E01](./use-cases/Listeners.md#e01-an-insert-called-off), [E02](./use-cases/Listeners.md#e02-a-move-called-off), [E03](./use-cases/Listeners.md#e03-a-delete-called-off) |
| choose the parent, or the tree | [E14](./use-cases/Listeners.md#e14-a-listener-that-chooses-the-parent), [E18](./use-cases/Listeners.md#e18-a-listener-that-gives-a-new-node-its-tree-or-its-parent) |
| save the same node once more | [E12](./use-cases/Listeners.md#e12-a-listener-that-saves-the-node-once-more), [E13](./use-cases/Listeners.md#e13-a-listener-that-saves-the-node-that-is-being-deleted) |
| add, move or delete other nodes | [E05](./use-cases/Listeners.md#e05-a-listener-that-deletes-the-children-first) to [E08](./use-cases/Listeners.md#e08-a-listener-that-adds-a-node-while-another-is-deleted) |
| start another tree | [E17](./use-cases/Listeners.md#e17-a-listener-that-adds-a-node-to-the-tree-another-one-is-leaving), [E19](./use-cases/Listeners.md#e19-a-listener-that-starts-a-tree-while-another-is-started) |
| raise a counter | [E16](./use-cases/Listeners.md#e16-a-counter-raised-after-a-move-that-was-called-off), [K27](./use-cases/OwnModels.md#k27-a-counter-raised-amid-a-save) |

A model with a listener of its own for `creating`, `updating` or `deleting` pays one statement more for that write:
the position is read again after the listener.

## Where to register it

`booted()`, an observer, `booting()` or a trait: all of them work. Listeners from `booted()` and observers are called
after the package's own, those from `booting()` and from a trait named before `UseTree` ahead of it.

```php
class CategoryObserver
{
    public function deleting(Category $category): ?bool
    {
        return $category->is_protected ? false : null;
    }
}

#[ObservedBy(CategoryObserver::class)]
class Category extends Model
{
    use UseTree;
}
```

A job or a mail about a change should wait for the transaction: let the observer implement
`ShouldHandleEventsAfterCommit`. Listeners that take part in the write, or may call it off, must not.

## Without events

`saveQuietly()`, `deleteQuietly()`, `Model::withoutEvents()` and a seeder with `WithoutModelEvents` switch your
listeners off, and the package with them. What comes of it is in
[Limitations](./Limitations.md#quiet-writes-go-past-the-tree). To spare your listeners alone, give them a switch of
their own.

## Related

- [Listeners and Transactions](./use-cases/Listeners.md) — nineteen use cases with their trees
- [Transactions](./Transactions.md) — taking a write back, two writers at once
- [Architecture](./Architecture.md) — what the package does on which event
