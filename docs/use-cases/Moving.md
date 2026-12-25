# Moving Nodes: Use Cases

A node moves with everything below it. [Managing Nodes](../ManagingNodes.md) explains the rules.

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

## M01. To any place, next to or inside any other node

The four methods that place a new node move one that is there. `save()` writes a move to another parent.

```php
$phones->appendTo($laptops)->save();
```

```text
Catalogue
├── Laptops
│   ├── Gaming
│   └── Phones
│       ├── Android
│       └── Apple
└── Audio
```

```php
$audio->insertBefore($apple)->save();
```

```text
Catalogue
└── Laptops
    ├── Gaming
    └── Phones
        ├── Android
        ├── Audio
        └── Apple
```

## M02. Through objects read before somebody else's write

Both nodes are read back before the move, so it goes by where they are now.

```php
Category::make(['title' => 'New'])->prependTo(Category::find($catalogue->id))->save();
Category::find($audio->id)->appendTo(Category::find($laptops->id))->save();

// Both were read before either of the two.
$gaming->insertAfter($audio)->forceSave();
```

```text
Catalogue
├── New
├── Phones
│   ├── Android
│   └── Apple
└── Laptops
    ├── Audio
    └── Gaming
```

`forceSave()` is there because the parent stays the same, see
[M08](#m08-to-another-place-under-the-same-parent).

## M03. Swap with a sibling

```php
$phones->down();   // => true
```

```text
Catalogue
├── Laptops
│   └── Gaming
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

`up()` goes the other way.

## M04. Swap at the edge

There is nobody to swap with, and nothing is written.

```php
$phones->up();        // => false
$audio->down();       // => false
$catalogue->down();   // => false
```

## M05. By the parent column

A form that edits the parent like any other field moves the node, to the end of the new parent.

```php
$phones->update(['parent_id' => $audio->id]);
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

## M06. Through the relation

```php
$gaming->parent()->associate($phones);
$gaming->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   ├── Apple
│   └── Gaming
├── Laptops
└── Audio
```

## M07. Together with another change

One save writes both.

```php
$audio->fill(['title' => 'Sound'])->prependTo($catalogue)->forceSave();
$gaming->fill(['title' => 'Consoles'])->appendTo($catalogue)->save();
```

```text
Catalogue
├── Sound
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
└── Consoles
```

## M08. To another place under the same parent

Such a move changes no attribute of the model, so `save()` finds nothing to write. `forceSave()` makes it.

```php
$audio->insertBefore($phones)->save();
$catalogue->refresh()->children;   // => ['Phones', 'Laptops', 'Audio']

$audio->insertBefore($phones)->forceSave();
$catalogue->refresh()->children;   // => ['Audio', 'Phones', 'Laptops']
```

## M09. One object, again and again

There is no need for `refresh()` in between.

```php
$phones->appendTo($laptops)->save();
$phones->appendTo($audio)->save();
$phones->prependTo($gaming)->save();
```

```text
Catalogue
├── Laptops
│   └── Gaming
│       └── Phones
│           ├── Android
│           └── Apple
└── Audio
```

## M10. Into its own branch

```php
$phones->appendTo($android)->save();              // throws Exception
$phones->update(['parent_id' => $android->id]);   // throws Exception
```

## M11. Beside a root

```php
$phones->insertBefore($catalogue)->save();   // throws UniqueRootException
```

To make a node a root see [M20](#m20-out-of-its-tree-to-be-a-root).

## M12. To a node that is not saved or not there

```php
$phones->appendTo(Category::make(['title' => 'Unsaved']))->save();   // throws UnsavedNodeException
$laptops->update(['parent_id' => 404]);                              // throws NotSupportedException
```

## M13. A node whose row is gone

Somebody has deleted it since it was read.

```php
Category::find($android->id)->delete();

$android->appendTo($laptops)->save();   // throws ModelNotFoundException
```

## M14. Another attribute changed

A save that does not touch the parent moves nothing, even when the object is out of date.

```php
Category::find($android->id)->appendTo(Category::find($laptops->id))->save();

$android->update(['title' => 'Google']);
```

```text
Catalogue
├── Phones
│   └── Apple
├── Laptops
│   ├── Gaming
│   └── Google
└── Audio
```

## M15. Several nodes through the relation

```php
$audio->children()->saveMany([$apple, $gaming]);
```

```text
Catalogue
├── Phones
│   └── Android
├── Laptops
└── Audio
    ├── Apple
    └── Gaming
```

## M16. A node looked up by something else

For a synchronization that knows a node by its code or its slug.

```php
Category::updateOrCreate(['title' => 'Apple'], ['parent_id' => $laptops->id]);
```

```text
Catalogue
├── Phones
│   └── Android
├── Laptops
│   ├── Gaming
│   └── Apple
└── Audio
```

## M20. Out of its tree, to be a root

On a model with many trees. The branch comes along, and the tree it left closes up.

<!-- model: Menu -->

```text
Header
├── Products
│   ├── New
│   └── Sale
└── About
```

```php
$products->makeRoot()->save();
```

```text
Header
└── About
Products
├── New
└── Sale
```

`$products->saveAsRoot()` is the same. A model with one tree has room for one root and raises `Exception`.

## M21. To be a root, by the parent column

<!-- model: Menu -->

```text
Header
├── Products
│   └── Sale
└── About
```

```php
$products->update(['parent_id' => null]);
```

```text
Header
└── About
Products
└── Sale
```

## M22. To be a root in a tree of your choice

<!-- model: Menu -->

```text
Header
├── Products
│   └── Sale
└── About
```

```php
$products->setTree(42)->makeRoot()->save();

$sale->refresh()->treeValue();   // => 42
```

## M23. To be a root in a tree that has one

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
$about->setTree($footer->treeValue())->makeRoot()->save();   // throws UniqueRootException
```

## M24. To any place in another tree

A root may go as well: its tree is empty then, and gone.

<!-- model: Menu -->

```text
Header
├── Products
│   └── Sale
└── About
Footer
└── Contacts
```

```php
$products->prependTo($footer)->save();
```

```text
Header
└── About
Footer
├── Products
│   └── Sale
└── Contacts
```

```php
$header->appendTo($contacts)->save();
```

```text
Footer
├── Products
│   └── Sale
└── Contacts
    └── Header
        └── About
```

## M25. To another tree by the parent column

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
$about->update(['parent_id' => $footer->id]);

$about->treeValue() === $footer->treeValue();   // => true
```

```text
Header
Footer
├── Contacts
└── About
```

## M26. A whole tree to a new tree id

<!-- model: Menu -->

```text
Header
└── About
```

```php
$header->setTree(42)->save();

$about->refresh()->treeValue();   // => 42
```

## M27. A whole tree to an id that is taken

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
$header->setTree($footer->treeValue())->save();   // throws UniqueRootException
```

To join two trees, put one root under the other: `$header->appendTo($footer)->save()`.

## M28. A single node to another tree id

A node is in the tree of its parent, so the id alone can not be changed. Move it to a node of that tree, or
make it a root.

<!-- model: Menu -->

```text
Header
└── About
```

```php
$about->setTree(42)->save();   // throws Exception
```

## Related

- [Creating](./Creating.md) — the same places for a new node
- [Listeners](./Listeners.md) — moves that a listener calls off, or takes part in
- [Managing Nodes](../ManagingNodes.md) — the rules and what they cost
- [All use cases](./README.md)
