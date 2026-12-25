# Transactions

> **Two rules for an application that writes to its trees.** Open a transaction around every write that has more
> than one node in it or matters to somebody. Lock the root in it if two requests may write to one tree.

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

## Why the package opens none

Only the application knows what belongs together: one move, or the move and the entry in the log about it. So
opening the transaction is left to you.

A move takes five statements. Should the process die or the connection break between the second and the third,
the tree is left half renumbered. In a transaction it is as if nothing had happened:

```php
DB::transaction(static function () use ($phones, $audio) {
    $phones->appendTo($audio)->save();
});
```

```text
Catalogue
├── Laptops
│   └── Gaming
└── Audio
    └── Phones
        ├── Android
        └── Apple
```

What needs no transaction: reading, and a write that is **refused**. When a listener, the package or a constraint of
the database turns a node down, the tree is as it was before, see
[K15](./use-cases/OwnModels.md#k15-the-database-refuses-with-no-transaction-around).

## Several writes

```php
DB::transaction(static function () use ($catalogue, $phones, $laptops) {
    $devices = Category::make(['title' => 'Devices']);
    $devices->prependTo($catalogue)->save();

    $phones->appendTo($devices)->save();
    $laptops->appendTo($devices)->save();
});
```

```text
Catalogue
├── Devices
│   ├── Phones
│   │   ├── Android
│   │   └── Apple
│   └── Laptops
│       └── Gaming
└── Audio
```

No `refresh()` is needed in between. Every write reads the rows it rests on.

## After a rollback

The rows are back, the objects are not: `$phones->parent_id` still names the new parent. The next write of the
package goes by the row, so nothing breaks. For anything else read the node again.

```php
DB::beginTransaction();
$phones->appendTo($audio)->save();
DB::rollBack();

$phones->parent_id === $audio->id;             // => true
$phones->refresh()->parent_id === $audio->id;  // => false
```

## Two writers at once

Two requests that write to one tree at the same moment read the same bounds, make room at the same place, and break
the tree.

> [!WARNING]
> A transaction alone does not prevent this. The second request may have read the bounds before the first one has
> committed. It waits at its first `UPDATE`, and then goes on with the numbers it had.

Lock the root of the tree **first**, inside the transaction. Every writer that does so waits there, and reads the
bounds after the one before it is done:

```php
DB::transaction(static function () use ($android, $audio) {
    Category::root()->lockForUpdate()->first();

    $android->appendTo($audio)->save();
}, 3);
```

```text
Catalogue
├── Phones
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
    └── Android
```

The nodes may have been read before the lock. The package reads both rows again before it writes. What you have
decided by the old state, "is this branch still empty?", has to be asked after the lock.

This is written for the default isolation level of PostgreSQL, `READ COMMITTED`. Readers are never blocked by it.

## Two writers and many trees

Lock the tree that is written to, and leave the others to their writers. A move from one tree to another writes to
both. Lock both, always in the same order, or two moves in opposite directions wait for each other:

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
DB::transaction(static function () use ($about, $footer) {
    Menu::root()
        ->whereIn('tree_id', [$about->treeValue(), $footer->treeValue()])
        ->orderBy('id')
        ->lockForUpdate()
        ->get();

    $about->appendTo($footer)->save();
}, 3);
```

```text
Header
Footer
├── Contacts
└── About
```

## Other ways to keep writers apart

| Way | When |
|---|---|
| `Cache::lock("tree:$treeId")->block(5, fn() => DB::transaction(...))` | the tree has no root to lock yet, or several databases are involved. The lock goes **around** the transaction |
| a queue with one worker, or the `WithoutOverlapping` middleware by tree | many changes that nobody waits for |

## One root, whoever is first

A tree with no root has nothing to lock. When two requests may start the same tree, let the database see to it that
one of them fails:

```php
DB::statement('create unique index categories_one_root on categories ((1)) where parent_id is null');

$second = ['title' => 'Second', 'lft' => 1, 'rgt' => 2, 'lvl' => 0];

DB::table('categories')->insert($second);   // throws UniqueConstraintViolationException
```

On a model with `SoftDeletes` add `and deleted_at is null`.

With many trees do not make such an index on the tree column: `makeRoot()` on a node that exists writes the parent
first and the tree after it, and would be refused in between. Use the `Cache::lock()` from the table above.

## Trying again

`DB::transaction($callback, 3)` runs the callback again after a deadlock. That is safe with the objects of the first
attempt: moves, inserts and deletes do on the second attempt what they did on the first, see
[K28](./use-cases/OwnModels.md#k28-a-transaction-that-is-run-again).

## Replicas

What a write rests on is read from the server that is written to, so a replica that is behind does no harm to the
tree. Your own reads right after a write may still see the old one: set `sticky` for the connection.

## Another connection

`DB::transaction()` opens the transaction on the default connection. For a model on another one:

```php
$node->getConnection()->transaction(static fn() => $node->appendTo($target)->save());
```

## Related

- [Listeners and Transactions](./use-cases/Listeners.md) — what is left after a refusal, case by case
- [Limitations](./Limitations.md#the-package-opens-no-transactions) — the same in one paragraph
- [Performance](./Performance.md) — how many rows a write locks
