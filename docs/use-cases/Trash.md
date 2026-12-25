# The Trash: Use Cases

What a model with `SoftDeletes` does differently. A trashed node keeps its place in the tree, and that
explains the rest: see [Soft Deletes](../SoftDeletes.md).

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$firstDay` is "First day", and trashed ones are read with `withTrashed()`.

<!-- model: Page -->

```text
Handbook
├── Onboarding
│   ├── First day
│   └── Equipment
├── Benefits
│   └── Vacation
└── Security
```

## R01. A node to the trash

Its children stay below it. They are still found, though the way to them goes through a node that is hidden.

```php
$onboarding->delete();   // => true

$handbook->descendants;   // => ['First day', 'Equipment', 'Benefits', 'Vacation', 'Security']
```

```text
Handbook
├── Onboarding (trashed)
│   ├── First day
│   └── Equipment
├── Benefits
│   └── Vacation
└── Security
```

## R02. A branch to the trash

Mind the `false`: without it the rows are removed for good, see [R12](#r12-a-branch-out-of-the-trash-and-out-of-the-table).

```php
$onboarding->deleteWithChildren(false);
```

```text
Handbook
├── Onboarding (trashed)
│   ├── First day (trashed)
│   └── Equipment (trashed)
├── Benefits
│   └── Vacation
└── Security
```

## R03. Everything below a node to the trash

```php
$onboarding->removeDescendants();
```

```text
Handbook
├── Onboarding
│   ├── First day (trashed)
│   └── Equipment (trashed)
├── Benefits
│   └── Vacation
└── Security
```

## R04. Back, alone

```text
Handbook
├── Onboarding (trashed)
│   ├── First day (trashed)
│   └── Equipment (trashed)
└── Benefits
```

```php
$onboarding->restore();
```

```text
Handbook
├── Onboarding
│   ├── First day (trashed)
│   └── Equipment (trashed)
└── Benefits
```

## R05. Back with everything above

A page is of no use when the way to it is in the trash.

```text
Handbook
├── Onboarding (trashed)
│   ├── First day (trashed)
│   └── Equipment (trashed)
└── Benefits
```

```php
$firstDay->restoreWithParents();
```

```text
Handbook
├── Onboarding
│   ├── First day
│   └── Equipment (trashed)
└── Benefits
```

## R06. Back with everything below

```text
Handbook
├── Onboarding (trashed)
│   ├── First day (trashed)
│   └── Equipment (trashed)
└── Benefits
```

```php
$onboarding->restoreWithDescendants();
```

```text
Handbook
├── Onboarding
│   ├── First day
│   └── Equipment
└── Benefits
```

## R07. Back with what went at the same time

"First day" was thrown away long before the rest. Tell the moment, and it stays where it is.

```text
Handbook
├── Onboarding (trashed 2026-02-01)
│   ├── First day (trashed 2026-01-01)
│   └── Equipment (trashed 2026-02-01)
└── Benefits
```

```php
$onboarding->restoreWithDescendants($onboarding->deleted_at->toDateTimeString());
```

```text
Handbook
├── Onboarding
│   ├── First day (trashed 2026-01-01)
│   └── Equipment
└── Benefits
```

What was trashed at that moment or later comes back. `restoreWithParents()` takes a moment as well.

## R08. Back into a tree that has changed

Other nodes came and went meanwhile. The branch comes back to where it is by now.

```php
$benefits->deleteWithChildren(false);

Page::make(['title' => 'Welcome'])->prependTo($handbook)->save();
$onboarding->deleteWithChildren();

$benefits->restoreWithDescendants();
```

```text
Handbook
├── Welcome
├── Benefits
│   └── Vacation
└── Security
```

## R09. A branch moves with what is trashed in it

```php
$firstDay->delete();
$onboarding->appendTo($benefits)->save();
```

```text
Handbook
├── Benefits
│   ├── Vacation
│   └── Onboarding
│       ├── First day (trashed)
│       └── Equipment
└── Security
```

## R10. A swap steps over a trashed sibling

A user who presses "down" does not see the trashed one, and would take it for a button that does nothing.

```php
$benefits->delete();
$onboarding->down();   // => true
```

```text
Handbook
├── Benefits (trashed)
│   └── Vacation
├── Security
└── Onboarding
    ├── First day
    └── Equipment
```

## R11. A node out of the table

Now it gives up its place, and all its children go to its parent, trashed ones too.

```php
$firstDay->delete();
$onboarding->forceDelete();
```

```text
Handbook
├── First day (trashed)
├── Equipment
├── Benefits
│   └── Vacation
└── Security
```

## R12. A branch out of the trash and out of the table

`deleteWithChildren()` removes the rows unless told otherwise. What was trashed in the branch goes along.

```php
$firstDay->delete();
$onboarding->deleteWithChildren();
```

```text
Handbook
├── Benefits
│   └── Vacation
└── Security
```

## R13. A living root above trashed children

They would be left without a parent. Use `deleteWithChildren()`, or purge the children first.

```text
Handbook
└── Onboarding (trashed)
```

```php
$handbook->forceDelete();   // throws DeleteRootException
```

On a model with many trees it is the base `Exception`: the children have no parent to go to.

## R14. Trashed relatives

```text
Handbook
└── Onboarding (trashed)
    ├── First day (trashed)
    └── Equipment
```

```php
$onboarding->children;               // => ['Equipment']
$onboarding->childrenWithTrashed;    // => ['First day', 'Equipment']

$equipment->parent;                  // => null
$equipment->parentWithTrashed;       // => 'Onboarding'

$equipment->ancestors;                              // => ['Handbook']
$equipment->ancestors()->withTrashed()->get();      // => ['Handbook', 'Onboarding']
$onboarding->descendants()->withTrashed()->get();   // => ['First day', 'Equipment']
```

## R15. Empty the trash

Row by row, as `model:prune` does it. The order does not matter.

```text
Handbook
├── Onboarding (trashed)
│   ├── First day (trashed)
│   └── Equipment (trashed)
└── Benefits
```

```php
Page::onlyTrashed()->get()->each->forceDelete();
```

```text
Handbook
└── Benefits
```

The root of a single tree is the exception: when it is in the trash as well, `$root->deleteWithChildren()`
removes the tree.

## R16. Into a trashed branch

It is still a part of the tree. New nodes may go there, and others may be moved there.

```text
Handbook
├── Onboarding (trashed)
│   └── First day (trashed)
└── Security
```

```php
Page::make(['title' => 'Mentor'])->appendTo($onboarding)->save();
$security->insertBefore($firstDay)->save();
```

```text
Handbook
└── Onboarding (trashed)
    ├── Security
    ├── First day (trashed)
    └── Mentor
```

If that is not what you want, check `$parent->trashed()` first.

## R17. A restore called off

```text
Handbook
└── Onboarding (trashed)
    └── First day (trashed)
```

```php
Page::restoring(static fn(Page $page) => false);

$onboarding->restore();                  // => false
$onboarding->restoreWithDescendants();   // => false
$firstDay->restoreWithParents();         // => false
```

```text
Handbook
└── Onboarding (trashed)
    └── First day (trashed)
```

## R18. A branch around a node that was trashed before

The node keeps its date, so [R07](#r07-back-with-what-went-at-the-same-time) can tell it from the rest.

```text
Handbook
├── Onboarding
│   ├── First day (trashed 2026-01-01)
│   └── Equipment
└── Benefits
```

```php
$onboarding->deleteWithChildren(false);

$firstDay->refresh()->deleted_at->toDateString();                  // => '2026-01-01'
$equipment->refresh()->deleted_at->isSameDay(now());               // => true
```

## R19. A purge that was refused

The next delete is an ordinary one. Nothing on the object remembers that it was to be removed for good.

```php
$handbook->forceDelete();   // throws DeletedNodeHasChildrenException

$handbook->isForceDeleting();   // => false
```

## R20. The sibling next to a trashed one

`nextSibling()` is the node that borders this one. When that one is trashed, it finds nothing. For the closest
one that can be seen, take the first of all that follow.

```text
Handbook
├── Onboarding
├── Benefits (trashed)
└── Security
```

```php
$onboarding->nextSibling()->first();                   // => null
$onboarding->nextSibling()->withTrashed()->first();    // => 'Benefits'

$onboarding->nextSiblings()->defaultOrder()->first();             // => 'Security'
$security->prevSiblings()->defaultOrder(SORT_DESC)->first();      // => 'Onboarding'
```

## Related

- [Deleting](./Deleting.md) — a model without the trash
- [Soft Deletes](../SoftDeletes.md) — the rules
- [All use cases](./README.md)
