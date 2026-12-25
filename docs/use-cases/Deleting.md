# Deleting Nodes: Use Cases

What becomes of the children when a node goes. For a model with `SoftDeletes` see
[The Trash](./Trash.md). [Managing Nodes](../ManagingNodes.md#deleting) explains the rules.

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$phones` is "Phones".

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

> [!WARNING]
> Always delete through the model. `Category::query()->whereKey($id)->delete()` leaves a broken tree, see
> [H07](./Repairing.md#h07-a-node-deleted-through-a-query).

## D01. A node and everything below it

```php
$phones->deleteWithChildren();
```

```text
Catalogue
├── Laptops
│   └── Gaming
└── Audio
```

## D02. The children up to the parent

The node stays, as a leaf. Its children go right after it.

```php
$phones->moveChildrenToParent();
```

```text
Catalogue
├── Phones
├── Android
├── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## D03. The children of a root

A root has no parent to hand them to.

```php
$catalogue->moveChildrenToParent();   // throws Exception
```

## D04. A root with children

```php
$catalogue->delete();   // throws DeletedNodeHasChildrenException
```

## D05. A whole tree

```php
$catalogue->deleteWithChildren();
```

```text
(no rows)
```

## D08. A root with nothing below it

Where there may be many trees, the tree goes with it.

<!-- model: Menu -->

```text
Header
└── About
Footer
```

```php
$footer->delete();
```

```text
Header
└── About
```

A model with one tree keeps its root and raises `DeleteRootException`. To empty the table, use
`deleteWithChildren()`.

## D10. A node, its children going to its parent

```php
$phones->delete();
```

```text
Catalogue
├── Android
├── Apple
├── Laptops
│   └── Gaming
└── Audio
```

Something else can be done with them, see [K01](./OwnModels.md#k01-children-of-a-deleted-node-dealt-with-your-way).

## D11. Everything below a node

```php
$phones->removeDescendants();
```

```text
Catalogue
├── Phones
├── Laptops
│   └── Gaming
└── Audio
```

## D12. By key

`destroy()` deletes the models one by one, so the tree is kept in order.

```php
Category::destroy([$phones->id, $gaming->id]);   // => 2
```

```text
Catalogue
├── Android
├── Apple
├── Laptops
└── Audio
```

## D13. A collection, node by node

```php
Category::query()->whereIn('title', ['Phones', 'Audio'])->get()->each->delete();
```

```text
Catalogue
├── Android
├── Apple
└── Laptops
    └── Gaming
```

## D14. A branch that is gone already

A second request for the same branch does not touch what has taken its place.

```php
$phones->deleteWithChildren();
$phones->deleteWithChildren();   // throws ModelNotFoundException
```

## Related

- [The Trash](./Trash.md) — deleting that can be undone
- [Managing Nodes](../ManagingNodes.md#changing-what-a-delete-does) — strategies of your own
- [All use cases](./README.md)
