# Reading Nodes: Use Cases

Every read takes one statement, however deep the tree is. [Retrieving Nodes](../ReceivingNodes.md) explains
the rules.

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$phones` is "Phones".

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
│       └── Consoles
└── Audio
```

## Q01. The way up to the root

Breadcrumbs of a page.

```php
$consoles->parent;        // => 'Gaming'
$consoles->ancestors;     // => ['Catalogue', 'Laptops', 'Gaming']
$consoles->parents();     // => ['Catalogue', 'Laptops', 'Gaming']
$consoles->parents(1);    // => ['Laptops', 'Gaming']

$consoles->parentByLevel(1);   // => 'Laptops'
$consoles->getRoot();          // => 'Catalogue'
$catalogue->parent;            // => null
```

`parentsBuilder()` is the query behind `parents()`, for conditions of your own.

## Q02. The way up from a key

There is no need to read the node first. A key that is not there gives nothing.

```php
Category::parentsByModelId($consoles->id)->get();                  // => ['Catalogue', 'Laptops', 'Gaming']
Category::parentsByModelId($consoles->id, level: 1)->get();        // => ['Laptops', 'Gaming']
Category::parentsByModelId($gaming->id, andSelf: true)->get();     // => ['Catalogue', 'Laptops', 'Gaming']
Category::parentsByModelId(404)->get();                            // => []
```

## Q03. Everything below

```php
$catalogue->children;                 // => ['Phones', 'Laptops', 'Audio']
$laptops->descendants;                // => ['Gaming', 'Consoles']
$catalogue->descendants()->count();   // => 7
$audio->descendants;                  // => []
```

## Q04. Everything below, to a depth

```php
$catalogue->newNestedSetQuery()->descendantsQuery(1)->get();         // => ['Phones', 'Laptops', 'Audio']
$laptops->newNestedSetQuery()->descendantsQuery(1)->get();           // => ['Gaming']
$laptops->newNestedSetQuery()->descendantsQuery(1, true)->get();     // => ['Laptops', 'Gaming']
```

The depth counts from the node. The second argument adds the node itself, the third turns the order around.

## Q05. The siblings

"Previous" and "next" at the bottom of an article.

```php
$laptops->siblings()->defaultOrder()->get();          // => ['Phones', 'Audio']
$laptops->siblingsAndSelf()->defaultOrder()->get();   // => ['Phones', 'Laptops', 'Audio']

$laptops->prevSibling()->first();   // => 'Phones'
$laptops->nextSibling()->first();   // => 'Audio'
$audio->nextSibling()->first();     // => null

$audio->prevSiblings()->get();      // => ['Phones', 'Laptops']
$phones->nextSiblings()->get();     // => ['Laptops', 'Audio']
```

## Q06. Beside a root

There is nothing beside a root in its tree. The other roots are [Q21](#q21-the-other-roots).

```php
$catalogue->nextSibling()->first();   // => null
$catalogue->prevSiblings()->get();    // => []
```

## Q07. The nodes before and after, anywhere

By position rather than by parent. What comes after a node includes everything inside it.

```php
$laptops->prevNodes()->defaultOrder()->get();   // => ['Catalogue', 'Phones', 'Android', 'Apple']
$laptops->nextNodes()->defaultOrder()->get();   // => ['Gaming', 'Consoles', 'Audio']

$laptops->prev()->first();   // => 'Phones'
$laptops->next()->first();   // => 'Audio'
```

`prev()` and `next()` give the node that ends right before this one or starts right after it.

## Q08. The leaves

```php
$catalogue->newNestedSetQuery()->leaves()->get();    // => ['Android', 'Apple', 'Consoles', 'Audio']
$catalogue->newNestedSetQuery()->leaves(1)->get();   // => ['Audio']
$laptops->newNestedSetQuery()->leaves()->get();      // => ['Consoles']

Category::leaf()->defaultOrder()->get();   // => ['Android', 'Apple', 'Consoles', 'Audio']
```

## Q09. One slice of the tree

```php
Category::root()->first();                          // => 'Catalogue'
Category::notRoot()->count();                       // => 7
Category::byLevel(2)->defaultOrder()->get();        // => ['Android', 'Apple', 'Gaming']
Category::toLevel(1)->defaultOrder()->get();        // => ['Catalogue', 'Phones', 'Laptops', 'Audio']
Category::byParent($phones)->defaultOrder()->get();       // => ['Android', 'Apple']
Category::byParent($phones->id)->defaultOrder()->get();   // => ['Android', 'Apple']
```

## Q10. A branch as a condition in a query

```php
Category::query()->whereDescendantOf($laptops)->defaultOrder()->get();   // => ['Gaming', 'Consoles']
Category::query()->whereDescendantOf($laptops->id)->count();             // => 2
Category::query()->whereDescendantOf($laptops, andSelf: true)->count();  // => 3

Category::query()->whereAncestorOf($gaming)->get();   // => ['Catalogue', 'Laptops']
```

What hangs on the nodes is found the same way. The goods of a section with everything below it:

```php
Product::create(['title' => 'Station', 'category_id' => $consoles->id]);
Product::create(['title' => 'Speaker', 'category_id' => $audio->id]);

Product::query()
    ->whereIn('category_id', Category::query()->whereDescendantOf($laptops, andSelf: true)->select('id'))
    ->get();   // => ['Station']
```

## Q11. Nodes by what they have

```php
Category::query()->has('children', '>', 1)->defaultOrder()->get();       // => ['Catalogue', 'Phones']
Category::query()->doesntHave('descendants')->defaultOrder()->get();     // => ['Android', 'Apple', 'Consoles', 'Audio']

Category::query()
    ->whereHas('descendants', static fn($query) => $query->where('title', 'Consoles'))
    ->defaultOrder()
    ->get();   // => ['Catalogue', 'Laptops', 'Gaming']
```

And how much, without loading it:

```php
$node = Category::query()->withCount(['children', 'descendants'])->find($laptops->id);

$node->children_count;      // => 1
$node->descendants_count;   // => 2
```

## Q12. Relations of many nodes

One statement for each relation, for all the nodes together.

```php
$nodes = Category::query()->with(['ancestors', 'children'])->get()->keyBy('title');

$nodes['Consoles']->ancestors;   // => ['Catalogue', 'Laptops', 'Gaming']
$nodes['Phones']->children;      // => ['Android', 'Apple']
```

## Q13. Another order

The order of the tree comes first wherever the package applies it. `reorder()` takes its place.

```php
$catalogue->children()->reorder('title')->get();             // => ['Audio', 'Laptops', 'Phones']
$phones->newQuery()->defaultOrder(SORT_DESC)->first();   // => 'Audio'
```

`orderBy()` instead of `reorder()` changes nothing: no two nodes share a place, so there is no tie to break.

## Q14. What a node knows about itself

No statement at all: it goes by the columns of the row.

```php
$catalogue->isRoot();   // => true
$audio->isLeaf();       // => true
$gaming->isLevel(2);    // => true

$consoles->isDescendantOf($laptops);   // => true
$consoles->isDirectChildOf($laptops);  // => false
$gaming->isDirectChildOf($laptops);    // => true
$laptops->isEqualTo($gaming);          // => false
```

`isChildOf()` is another name of `isDescendantOf()`, and true at any depth.

## Q15. A branch of a node that is not there

```php
Category::query()->whereDescendantOf(404)->get();   // throws ModelNotFoundException
```

An empty result would look like a leaf.

## Q16. The position, whatever the columns are called

For code that works with any model.

```php
$laptops->leftValue();     // => 8
$laptops->rightValue();    // => 13
$laptops->levelValue();    // => 1
$laptops->parentValue() === $catalogue->id;   // => true

(string)$laptops->leftAttribute();     // => 'lft'
(string)$laptops->parentAttribute();   // => 'parent_id'
$laptops->isMulti();                   // => false
$laptops->treeValue();                 // => null
```

## Q20. One tree out of many

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
Menu::byTree($footer->treeValue())->defaultOrder()->get();   // => ['Footer', 'Contacts']
Menu::root()->orderBy('tree_id')->get();                     // => ['Header', 'Footer']
```

What starts from a node stays in its tree by itself: `$header->descendants` never gives "Contacts".

## Q21. The other roots

Roots have the same parent: none. So the siblings of a root are the roots of the other trees.

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
$header->siblings()->get();       // => ['Footer']
$header->nextSiblings()->get();   // => []
```

A single tree has one root, and that has no siblings.

## Q22. Nodes by what their relatives have

```php
Category::query()->has('children.children')->defaultOrder()->get();     // => ['Catalogue', 'Laptops']
Category::query()->has('parent.ancestors')->defaultOrder()->get();      // => ['Android', 'Apple', 'Gaming', 'Consoles']
```

## Q23. The way up, with a condition on top

The closest node above that has a setting of its own: inherited access rights, a template, a tax rate.

```php
$laptops->update(['access' => 'staff']);

Category::parentsByModelId($consoles->id)
    ->whereNotNull('access')
    ->defaultOrder(SORT_DESC)
    ->first();   // => 'Laptops'
```

## Q24. A branch page by page

For an export of a branch that does not fit into memory. Name the key: the nodes come in its order.

```php
$titles = [];

foreach ($catalogue->descendants()->lazyById(100, 'id') as $node) {
    $titles[] = $node->title;
}

count($titles);   // => 7
```

`chunkById()` works as well, and so does `children()`.

## Q25. Relations that load themselves

With `Model::automaticallyEagerLoadRelationships()` in a service provider, a loop over `$node->children` takes
one statement for all the nodes of a level, not one for each.

```php
Model::automaticallyEagerLoadRelationships();

DB::enableQueryLog();

Category::query()->get()->each(static fn(Category $node) => $node->children->count());

count(DB::getQueryLog());   // => 2

Model::automaticallyEagerLoadRelationships(false);
```

For a whole tree [`toTree()`](./Collections.md#t01-a-flat-result-becomes-a-tree) takes one.

## Related

- [Collections](./Collections.md) — a result as a tree
- [Retrieving Nodes](../ReceivingNodes.md) — the rules and the order of results
- [Performance](../Performance.md) — what reads cost
- [All use cases](./README.md)
