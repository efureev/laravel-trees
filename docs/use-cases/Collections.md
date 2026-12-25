# Collections and Tables: Use Cases

What can be done with nodes that are read already. [Collections](../Collections.md) and
[Console Output](../Console.md) explain the methods.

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

## T01. A flat result becomes a tree

One statement for the whole tree, and none to walk it.

```php
$tree = Category::query()->defaultOrder()->get()->toTree();

$tree->count();        // => 1
$tree->totalCount();   // => 7

$tree->first()->children;                       // => ['Phones', 'Laptops', 'Audio']
$tree->first()->children->first()->children;    // => ['Android', 'Apple']
```

For an API, as nested arrays or as JSON:

```php
$array = $tree->toArray();

$array[0]['children'][0]['title'];                  // => 'Phones'
$array[0]['children'][0]['children'][1]['title'];   // => 'Apple'
```

`$tree->toJson()` gives the same as a string. `makeHidden()` keeps the columns of the tree out of it.

## T02. A branch of a result

By the node or by its key, which may come from a request as a string.

```php
$nodes = Category::query()->defaultOrder()->get();

$nodes->toTree($phones);                 // => ['Android', 'Apple']
$nodes->toTree((string)$laptops->id);    // => ['Gaming']
```

What comes back are the children of that node, each with its own linked below.

## T03. Back up from a leaf

`parent` is filled in on request. No statement is sent.

```php
$tree = Category::query()->defaultOrder()->get()->toTree(setParentRelations: true);
$leaf = $tree->first()->children->first()->children->first();

$leaf;                   // => 'Android'
$leaf->parent;           // => 'Phones'
$leaf->parent->parent;   // => 'Catalogue'
```

## T04. A few deep nodes become breadcrumbs

A search finds nodes here and there. `toBreadcrumbs()` reads what is above them, for all of them in one
statement, and links the lot.

```php
$found = Category::query()->whereIn('title', ['Apple', 'Gaming'])->defaultOrder()->get();
$tree  = $found->toBreadcrumbs();

$tree;                                         // => ['Catalogue']
$tree->first()->children;                      // => ['Phones', 'Laptops']
$tree->first()->children->first()->children;   // => ['Apple']
```

"Android" is not there: it was not found, and leads to nothing that was.

## T05. The roots of a result

```php
Category::query()->defaultOrder()->get()->getRoots();             // => ['Catalogue']
Category::query()->where('title', 'Phones')->get()->getRoots();   // => []
```

A root is a node with no parent, not the topmost node of a result.

## T06. An empty result

It stays empty, and nothing has to be checked first.

```php
$nothing = Category::query()->where('title', 'Tablets')->get();

$nothing->toTree();          // => []
$nothing->toBreadcrumbs();   // => []
$nothing->getRoots();        // => []
```

## T07. A tree in the console

`$output` is the output of an artisan command, `$this->output`.

```php
Table::fromTree(Category::query()->defaultOrder()->get()->toTree())
    ->setExtraColumns(['title' => 'Title'])
    ->draw($output);
```

```console
+-------+--------------+-----------+
| Level | ID           | Title     |
+-------+--------------+-----------+
| 0     |  + 1         | Catalogue |
| 1     |      + 2     | Phones    |
| 2     |          - 3 | Android   |
| 2     |          - 4 | Apple     |
| 1     |      + 5     | Laptops   |
| 2     |          - 6 | Gaming    |
| 1     |      - 7     | Audio     |
+-------+- Total nodes: 7 ---------+
```

`Table::fromModel($catalogue)` reads the tree itself, and `Table::fromQuery($query)` runs your query.

## T08. The missing nodes in between

The two steps of `toBreadcrumbs()`, one at a time: to load a relation or to sort in between.

```php
$nodes = Category::query()->where('title', 'Gaming')->get();

$nodes->fillMissingIntermediateNodes();
$nodes->sortBy('lft')->pluck('title')->values();   // => ['Catalogue', 'Laptops', 'Gaming']

$nodes->linkNodes();
$nodes->getRoots()->first()->children;   // => ['Laptops']
```

## T09. A table of a collection at hand

```php
Table::fromModel($catalogue)
    ->setCollection(Category::query()->toLevel(1)->defaultOrder()->get()->toTree())
    ->setExtraColumns(['title' => 'Title'])
    ->setOffset('. ')
    ->hideLevel()
    ->draw($output);
```

```console
+--------+-----------+
| ID     | Title     |
+--------+-----------+
|  + 1   | Catalogue |
| .  - 2 | Phones    |
| .  - 5 | Laptops   |
| .  - 7 | Audio     |
+-- Total nodes: 4 --+
```

`setOutput()` names the output ahead of `draw()`.

## T10. A branch in the console

```php
Table::fromModel($phones)->setExtraColumns(['title' => 'Title'])->draw($output);
```

```console
+-------+--------------+---------+
| Level | ID           | Title   |
+-------+--------------+---------+
| 1     |      + 2     | Phones  |
| 2     |          - 3 | Android |
| 2     |          - 4 | Apple   |
+-------+ Total nodes: 3 --------+
```

## Related

- [Reading](./Reading.md) — getting the nodes
- [Collections](../Collections.md) — the methods
- [Console Output](../Console.md) — columns and looks of a table
- [All use cases](./README.md)
