# Health Checks and Fixing

> **Bounds can drift.** A crashed move, a manual `UPDATE`, an import, a delete that went through
> a query — any of these leaves the numbering inconsistent while the rows look fine.

## Checking

```php
use Fureev\Trees\Healthy\HealthyChecker;

$checker = new HealthyChecker(Category::class);

$checker->isBroken();        // bool
$checker->getTotalErrors();  // int
$checker->check();           // ['OddnessCheck' => 0, 'DuplicatesCheck' => 2, …], one entry per check
```

## The checks

| Check | Counts nodes that |
|---|---|
| `OddnessCheck` | have an impossible `lft`/`rgt` pair — `lft >= rgt`, or a span of even width |
| `DuplicatesCheck` | share a bound value with another node in the same tree |
| `WrongParentCheck` | have a `parent_id` or a level that disagrees with where their bounds place them |
| `MissingParentCheck` | have a `parent_id` pointing at a row that no longer exists |

| Check | Counts trees that |
|---|---|
| `RangeCheck` | have holes in the numbering — bounds vacated and never reclaimed |
| `RootCheck` | do not have exactly one root |

`HealthyChecker` runs all six. Each runs on its own as well:

```php
use Fureev\Trees\Healthy\DuplicatesCheck;

(new DuplicatesCheck(Category::class))->check();   // number of offending nodes
```

> [!NOTE]
> `WrongParentCheck` compares each node with the parent its `parent_id` names: the parent has to
> enclose it and sit exactly one level above. It also counts how many nodes the bounds put each one
> inside of, which has to be its level. That finds two nodes that lie astride one another, a node
> inside one that is not its parent, and a tree whose levels are all off by the same number.

The checks group and join on equality, so they scan rather than compare every node with every
other. A hundred thousand nodes take about 50 ms.

> [!NOTE]
> The last two count trees because a hole in the numbering and a missing root belong to the tree,
> and no single node is to blame.

Pass the model itself rather than its class name when it lives on a connection of its own, or
when `getScopeAttributes()` narrows its queries by attributes the check has to see:

```php
(new HealthyChecker($node))->check();
```

## Fixing

The repair rebuilds the bounds from the `parent_id` links, which survive most kinds of damage.

```php
Category::fixTree();              // a single tree
Category::fixTree($root);         // one root's tree
Category::query()->fixSubTree($node);   // one subtree
Category::fixMultiTree();         // every tree in the table
```

Each returns the number of nodes it changed; `fixMultiTree()` returns one count per tree. On a
multi-tree model `fixTree()` without a root repairs every tree, too.

> [!IMPORTANT]
> Repair rewrites the bounds of every node it touches, so it is still a last resort rather than
> routine maintenance: take a backup and check the result with `HealthyChecker`. What it is no
> longer is untested — an orphan, a cycle of parent links, a tree with no root at all, and
> several trees at once are all covered.

A node whose parent row is gone is attached to the root of the tree being repaired, and so is one
node of every cycle of parent links. Neither can be placed from its own link, and the bounds are
the damage being repaired, so the root is the one place known to be there. Only the node with the
broken link moves: whatever is below it still has its parent, and stays with it. A tree left with
no root at all gets one, out of the nodes that lost their parent.

On a multi-tree model a node belongs to the tree its parents lead to. Where `tree_id` says
otherwise it is `tree_id` that gets corrected, for the node and everything below it, and the trees on
both sides are repaired. Rows with no tree id are left alone.

A parent that exists is never replaced. If a global scope or `getScopeAttributes()` hides it from the
model, the repair raises an exception instead of taking it for gone, and writes nothing to that tree.
It does the same when the scope hides a child of a node it can see: numbered without that child, the
tree would lie on top of it. Run the repair on a model without the scope then.

The node you pass only says which tree or branch to repair. Its position is read from the row, so it
may have been loaded before the last write, and changes to it that are not saved are left for you.

`fixSubTree()` picks the branch by its bounds. When they take in a node whose parent is somewhere
else, the damage is not confined to the branch, and the whole tree is repaired.

Two roots in one tree stay two: which of them belongs elsewhere is not in the rows. `RootCheck` goes on
reporting them until one gets a tree of its own, and takes everything below it along:

```php
$second->setTree($freeTreeId)->save();
```

Trashed nodes take part like any other. They keep a place in the numbering, so a repair that
skipped them would hand their bounds to somebody else.

Repair cannot invent what is gone. If `parent_id` points at the wrong node, the rebuild follows
it, because that link is all it has.

## Preventing the damage

Most broken trees come from three things, all avoidable:

1. **Deleting or updating through a query.** Go through the model —
   [Limitations](./Limitations.md#never-delete-through-a-query).
2. **A move interrupted halfway.** Wrap writes in a transaction; the package opens none.
3. **Concurrent writes to one tree.** Lock the root first — [Transactions](./Transactions.md#two-writers-at-once).

## Related

- [Checking and Repairing](./use-cases/Repairing.md) — every kind of damage, with the tree before and after
- [Troubleshooting](./Troubleshooting.md) — symptoms and what they mean
- [Limitations](./Limitations.md) — why these three cause the damage
