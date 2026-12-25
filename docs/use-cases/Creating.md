# Creating Nodes: Use Cases

Every way to add a node, with the tree that comes of it. [Creating Nodes](../CreatingNodes.md) explains the
rules behind them.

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

## C01. The first root

A single tree has to be told that its first node is the root.

```text
(no rows)
```

```php
Category::make(['title' => 'Catalogue'])->makeRoot()->save();   // => true
```

```text
Catalogue
```

## C02. The first root, in one call

```text
(no rows)
```

```php
Category::make(['title' => 'Catalogue'])->saveAsRoot();   // => true
```

```text
Catalogue
```

## C03. The last child of a node

```php
$tablets = Category::make(['title' => 'Tablets']);
$tablets->appendTo($catalogue)->save();

$tablets->levelValue();   // => 1
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
├── Audio
└── Tablets
```

`appendTo()` alone writes nothing. The node is placed by `save()`.

## C04. The first child of a node

```php
Category::make(['title' => 'Tablets'])->prependTo($catalogue)->save();
```

```text
Catalogue
├── Tablets
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## C05. Before a sibling

```php
Category::make(['title' => 'Tablets'])->insertBefore($laptops)->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Tablets
├── Laptops
│   └── Gaming
└── Audio
```

## C06. After a sibling

```php
Category::make(['title' => 'Tablets'])->insertAfter($phones)->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Tablets
├── Laptops
│   └── Gaming
└── Audio
```

## C07. By the parent column alone

What a form or an API request brings is enough. The node becomes the last child. `parent_id` has to be
[fillable](./README.md#how-to-read-a-page).

```php
Category::create(['title' => 'Tablets', 'parent_id' => $catalogue->id]);
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
├── Audio
└── Tablets
```

## C08. Through the relation

```php
$phones->children()->create(['title' => 'Feature phones']);
$audio->children()->save(Category::make(['title' => 'Headphones']));
```

```text
Catalogue
├── Phones
│   ├── Android
│   ├── Apple
│   └── Feature phones
├── Laptops
│   └── Gaming
└── Audio
    └── Headphones
```

## C09. Several, through a parent loaded once

The parent does not have to be refreshed in between: its row is read before every write.

```php
foreach (['Headphones', 'Speakers', 'Microphones'] as $title) {
    Category::make(['title' => $title])->appendTo($audio)->save();
}

$audio->refresh()->children;   // => ['Headphones', 'Speakers', 'Microphones']
```

## C10. A chain, each below the one before

There is no limit to the depth but the integer that holds the level.

```php
$parent = $gaming;

foreach (['17 inch', '144 Hz', 'RTX'] as $title) {
    $node = Category::make(['title' => $title]);
    $node->appendTo($parent)->save();

    $parent = $node;
}

$parent->levelValue();           // => 5
$parent->ancestors()->get();     // => ['Catalogue', 'Laptops', 'Gaming', '17 inch', '144 Hz']
```

## C11. Next to or inside a node that is not saved

Such a node has no place yet, so nothing can be placed by it. Save the target first.

```php
$tablets = Category::make(['title' => 'Tablets']);
$covers  = Category::make(['title' => 'Covers']);

$covers->appendTo($tablets)->save();      // throws UnsavedNodeException
$covers->insertAfter($tablets)->save();   // throws UnsavedNodeException
```

## C12. Under a `parent_id` that names no node

```php
Category::create(['title' => 'Tablets', 'parent_id' => 404]);   // throws NotSupportedException
```

Validate the id with `exists:categories,id` to tell the user about it.

## C13. Beside a root

A sibling of a root would be a second root in the same tree.

```php
$tablets = Category::make(['title' => 'Tablets']);

$tablets->insertBefore($catalogue)->save();   // throws UniqueRootException
$tablets->insertAfter($catalogue)->save();    // throws UniqueRootException
```

## C14. Many at once

```php
$audio->children()->createMany([
    ['title' => 'Headphones'],
    ['title' => 'Speakers'],
]);

$audio->refresh()->children;   // => ['Headphones', 'Speakers']
```

Every node is a write of its own, three statements each. For thousands of them see
[H03](./Repairing.md#h03-an-import-that-has-the-parent-links-alone).

## C15. Unless it is there

The parent only counts when the node is created. One that is found stays where it is.

```php
Category::firstOrCreate(['title' => 'Tablets'], ['parent_id' => $catalogue->id]);
Category::firstOrCreate(['title' => 'Android'], ['parent_id' => $catalogue->id]);
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
├── Audio
└── Tablets
```

## C16. A copy of a node

`replicate()` copies the node without its children. The copy goes under the same parent, or where you put it.

```php
$phones->replicate()->fill(['title' => 'Phones, used'])->save();
$phones->replicate()->fill(['title' => 'Phones, broken'])->appendTo($audio)->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
├── Audio
│   └── Phones, broken
└── Phones, used
```

To copy a whole branch see [Copying a branch](../UseCases.md#copying-a-branch).

## C20. One more root

On a model with many trees every root starts a tree of its own.

<!-- model: Menu -->

```text
Header
├── Products
└── About
```

```php
$footer = Menu::make(['title' => 'Footer']);
$footer->makeRoot()->save();

$footer->treeValue() === $header->treeValue();   // => false
```

```text
Header
├── Products
└── About
Footer
```

A model with one tree refuses: `UniqueRootException`.

## C21. With no place given

A node that says nothing about its place becomes a root where there may be many. A model with one tree raises
`NotSupportedException`: it can not tell where the node belongs.

<!-- model: Menu -->

```text
Header
└── About
```

```php
Menu::create(['title' => 'Footer']);
```

```text
Header
└── About
Footer
```

## C22. A root in a tree of your choice

The id of a tenant, a site or a language can be the id of the tree.

<!-- model: Menu -->

```text
(no rows)
```

```php
$header = Menu::make(['title' => 'Header'])->setTree(42);
$header->makeRoot()->save();

$about = Menu::make(['title' => 'About']);
$about->appendTo($header)->save();

$about->treeValue();   // => 42
```

Only the root names the tree. Everything below it takes the tree of its parent.

## C23. A root in a tree that has one

<!-- model: Menu -->

```text
Header
└── About
```

```php
$footer = Menu::make(['title' => 'Footer'])->setTree($header->treeValue());

$footer->makeRoot()->save();   // throws UniqueRootException
```

## Related

- [Moving](./Moving.md) — putting a node somewhere else
- [Creating Nodes](../CreatingNodes.md) — the rules and what they cost
- [All use cases](./README.md)
