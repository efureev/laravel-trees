# Limitations

> **Read this before you commit to the package.** Nested sets buy fast reads with expensive
> writes, and this page is the price list. Nothing here is a bug — it is the shape of the design.

## At a glance

| Area | The limit |
|---|---|
| [Transactions](#the-package-opens-no-transactions) | The package opens none. Wrapping is on you |
| [Concurrency](#there-is-no-locking) | No locking. Two parallel writes can corrupt a tree, in transactions too |
| [Write cost](#writes-touch-half-the-tree) | Insert, move and delete shift the bounds of everything after them |
| [Deleting](#never-delete-through-a-query) | A query-level `delete()` breaks the tree, permanently |
| [Quiet writes](#quiet-writes-go-past-the-tree) | `saveQuietly()`, `deleteQuietly()` and `withoutEvents()` switch the package off |
| [Rows written by the model](#a-row-the-model-writes-itself-is-seen-too-late) | With a `performUpdate()` of your own, a few things a listener may do go unnoticed |
| [Global scopes](#a-global-scope-hides-nodes-from-writes) | A write does not shift the nodes a scope hides |
| [Timestamps](#a-write-stamps-every-node-it-shifts) | `updated_at` changes on every node that is renumbered |
| [Single trees](#a-single-tree-holds-exactly-one-root) | One root only; a node cannot be promoted to a root |
| [Soft deletes](#a-trashed-node-keeps-its-place) | A trashed node keeps its bounds and its place |
| [Databases](#postgresql-is-the-tested-database) | Tested on PostgreSQL only |
| [Key types](#a-tree-id-has-to-match-its-column) | `setTree()` takes the value as given; a string in an integer column compares unequal |
| [Semantics](#names-that-mean-something-slightly-different) | `isChildOf()` means "is a descendant"; several methods reorder for you |

---

## The package opens no transactions

Moving a node runs five separate statements. Between them the tree is inconsistent:
bounds have been shifted for part of the table and not for the rest.

The package never calls `beginTransaction()` — wrapping the call is the application's job.

```php
DB::transaction(static function () use ($node, $target) {
    $node->appendTo($target)->save();
});
```

> [!WARNING]
> Without a transaction, a failure halfway through a move leaves the tree broken, and nothing
> detects it until someone reads a subtree and gets the wrong nodes back.

A refusal is not such a failure. When a constraint turns down the row of a new node, or the delete of
one, the package takes back what it had prepared in the tree and passes the exception on. A
`ChildrenHandler` of your own is out of its reach: what that one did to the children stays done.

The readme recommends a transactional database for exactly this reason, but a transactional
database does nothing unless you open a transaction.

## There is no locking

The package never locks a tree. Two requests that write to the same tree at the same time read the same bounds, and
the result is not a tree. A transaction around each of them does not help: the second one may have read the bounds
before the first has committed.

If that can happen in your application, let the second one wait. Lock the root before the write, inside the
transaction:

```php
DB::transaction(static function () use ($node, $target) {
    Category::root()->lockForUpdate()->first();

    $node->appendTo($target)->save();
});
```

[Transactions](./Transactions.md#two-writers-at-once) has the rest: many trees, a tree that has no root yet, other ways
to do it.

## Writes touch half the tree

Nested sets number the nodes by walking the tree, so inserting or removing a node renumbers
everything positioned after it.

```
before insert          after inserting X under B
root  1 .............. 8      root  1 ................. 10
├── A  2 ... 3                ├── A  2 ... 3
└── B  4 ...... 7             └── B  4 ......... 9
    └── C  5 . 6                  ├── X  5 . 6      ← new
                                  └── C  7 . 8      ← shifted
```

| Operation | Statements | Made up of |
|---|---|---|
| Read a subtree, at any depth | **1** | one select |
| Read the ancestors of a node | **1** | one select |
| Insert a node | **3** | select the target, shift the bounds, insert |
| Move a node inside its tree | **5** | select, then four updates |
| Move a node to another tree | **5** | the same, plus the tree column travels with the subtree |
| Delete a leaf | **3** | refresh, delete, close the gap |

Counted from the query log on a live tree, not estimated.

The shift is a single `UPDATE`, but it can match a large share of the table. Nested sets suit
trees that are read far more often than they are written. A tree of hundreds of thousands of
nodes under constant edits is the wrong use for this model.

> [!TIP]
> Reads are where nested sets pay off: a whole subtree, however deep, is one query with no
> recursion.

## Never delete through a query

Deleting a node is bookkeeping, not a row removal: the gap it leaves has to be closed and its
children re-parented. That work lives in the model's events, and a query-level delete skips it.

```php
// Removes the row and leaves the tree broken
Category::query()->whereKey($id)->delete();

// Correct
Category::query()->findOrFail($id)->delete();
```

> [!WARNING]
> The damage is not repaired by deleting properly afterwards. A later delete trusts the bounds
> the query left behind, so it removes the wrong amount of space and the tree stays wrong.

To remove a node together with everything under it, use `deleteWithChildren()`.

## Quiet writes go past the tree

The bookkeeping hangs on the events of the model, and Laravel has several ways of not firing them.

| Call | What becomes of the tree |
|---|---|
| `deleteQuietly()`, `forceDeleteQuietly()` | the row goes, a hole stays, the children have no parent |
| `saveQuietly()` with a changed `parent_id` | the column is written, the node stays where it was |
| `saveQuietly()` after `appendTo()` and the like | nothing moves; a new node is refused by the database |
| `increment($column, $amount, ['parent_id' => $id])`, `decrement()` and the like | the column is written, the node stays where it was |
| `withoutEvents()`, a seeder with `WithoutModelEvents` | the same for everything inside |

`Category::fixTree()` puts the bounds right afterwards, going by `parent_id`.

## A row the model writes itself is seen too late

A model may write its row past `parent::performUpdate()`: with a statement of its own, or with
`increment('version', 1, $this->getDirty())`. The package sees such a row once it is written, and moves
the branch after it. By then the row does not tell any more where the node was, so with a listener that
steps in between these do not work:

- `setTree($id)->makeRoot()` when an `updating` listener gives the node a parent or moves it through
  another object, or when a `saving` listener ahead of the package's returns a value;
- a parent the node can not have, given by an `updating` listener: the exception comes, and the row is
  written already. A transaction takes it back.

With `parent::performUpdate()` all of them work, a counter raised ahead of it included.

## A global scope hides nodes from writes

The queries that shift the bounds carry the global scopes of the model, except the one of
`SoftDeletes`. This is right for a scope that keeps separate trees apart, a tenant each with a tree of
its own. It breaks the tree when the scope hides **some nodes of a tree** and shows the others: the
hidden ones keep their numbers while the rest move.

| Scope | Works |
|---|---|
| Hides or shows a tree as a whole | yes |
| Hides nodes inside a tree: drafts, another author's | no — filter in the queries that read instead |

The repair notices this and refuses, see [Health Checks and Fixing](./HealthAndFix.md#fixing).

## A write stamps every node it shifts

Shifting the bounds goes through an Eloquent query, so on a model with timestamps every node
that is renumbered gets a new `updated_at`, not only the one you saved. Do not build a cache key, a
sitemap or an incremental export on `updated_at` of a node. Keep a column of your own for the moment
its content changed.

## A single tree holds exactly one root

With a single-tree model, creating a second root raises `UniqueRootException`, and the first one
has to be created explicitly — a plain `create()` raises `NotSupportedException`, because the
package has no way to tell where the node belongs.

```php
Category::make($attributes)->makeRoot()->save();
Category::make($attributes)->saveAsRoot();
```

Promoting an existing node to a root is a multi-tree operation. On a single tree it raises
`Can not move a node as the root when Model is not set to "MultiTree"`, since there is no second
tree for it to become the root of.

## A trashed node keeps its place

Soft deleting does not renumber anything. The node keeps its bounds and stays where it was; only
the `deleted_at` column changes and the global scope hides it from queries.

That has consequences worth knowing:

- the gap is **not** closed, and the children are **not** moved up;
- the bounds of a trashed node keep shifting along with the rest of the tree, so restoring it
  puts it back in the right place;
- `deleteWithChildren()` on a soft-deleting model removes the subtree for real when forced, and
  that does take trashed descendants with it;
- a tree trashed as a whole does not hold its place against a new root: the check that a tree has
  one root sees living rows only. Restoring the old tree after that leaves two, so purge it first.
  A generated tree id never lands on a trashed tree.

## PostgreSQL is the tested database

The suite runs against PostgreSQL only, in CI and in the bundled Docker setup. MySQL appears in
one code path but no test exercises it. Other engines are unverified.

## A tree id has to match its column

`setTree()` stores what it is handed, without casting it to the column's type, and `treeValue()`
returns it the same way. The attribute goes through the cast, and so does a row read from the database:

```php
$node->setTree('777');        // integer column
$node->treeValue();           // '777', the string
$node->tree_id;               // 777, through the cast
$node->refresh()->treeValue();   // 777, as the database returns it
```

`isEqualTo()` compares tree values strictly, so a node written with `'777'` can compare unequal
to one written with `777` until both have been read back from the database. Pass the type the
column holds — an int for an integer column, a string for a UUID or ULID one.

The package does not cast on the way in on purpose: doing so would mean reading the model's
casts on every write, on the hot path, to catch a mistake in the call.

## Names that mean something slightly different

| Name | What it actually does |
|---|---|
| `isChildOf($node)` | True for a descendant at **any** depth, not only a direct child — it compares bounds. Kept under its historical name; `isDescendantOf()` is the same check, `isDirectChildOf()` the one level down |
| `orderBy()` after `children()`, `parents()` or `whereAncestorOf()` | Kept, but below `lft`. `lft` is unique within a tree, so the tie never happens and the ordering never applies — `reorder()` first |

> [!NOTE]
> `Fureev\Trees\Contracts\TreeModel` describes a node for static analysis; nothing implements it
> and nothing tests for it, so declaring it on a model of your own gains nothing. What makes a
> model a node is the `UseTree` trait, which is what `Helper::isTreeNode()` looks for.

## Related

- [Transactions](./Transactions.md) — how to deal with the first two
- [Performance](./Performance.md) — what each operation costs and how to keep it down
- [Managing Nodes](./ManagingNodes.md) — the correct way to move and delete
- [Health Checks and Fixing](./HealthAndFix.md) — detecting and repairing a broken tree
