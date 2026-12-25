# Checking and Repairing: Use Cases

What damages a tree, how to find out and how to mend it. [Health Checks and Fixing](../HealthAndFix.md)
explains the checks and the rules of the repair.

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$phones` is "Phones". The damage is done by queries that go past the models.

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## H01. Is the tree sound?

```php
$checker = new HealthyChecker(Category::class);

$checker->isBroken();         // => false
$checker->getTotalErrors();   // => 0

Category::fixTree();   // => 0
```

A sound tree is left alone. The number is how many nodes the repair has changed.

## H02. Bounds written past the model

An `UPDATE` by hand, a restored backup of a part of the table.

```php
DB::table('categories')->where('title', 'Gaming')->update(['lft' => 40, 'rgt' => 41, 'lvl' => 7]);

(new HealthyChecker(Category::class))->isBroken();   // => true

Category::fixTree();   // => 1
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## H03. An import that has the parent links alone

Insert the rows in bulk with zeros for the bounds, then let the repair work them out. It reads the tree in one
statement and writes each node with one, where creating the nodes through the model takes three for each and
shifts the bounds of the others every time.

```text
(no rows)
```

```php
$zeros = ['lft' => 0, 'rgt' => 0, 'lvl' => 0];

DB::table('categories')->insert([
    ['id' => 501, 'title' => 'Catalogue', 'parent_id' => null] + $zeros,
    ['id' => 502, 'title' => 'Phones', 'parent_id' => 501] + $zeros,
    ['id' => 503, 'title' => 'Android', 'parent_id' => 502] + $zeros,
    ['id' => 504, 'title' => 'Audio', 'parent_id' => 501] + $zeros,
]);

Category::fixTree();
```

```text
Catalogue
├── Phones
│   └── Android
└── Audio
```

Do both in one transaction, so that nobody reads a tree without bounds. With many trees in the table give the roots their `tree_id`, and call `Menu::fixMultiTree()`.

## H04. A branch whose parent is gone

The branch hangs from the root afterwards, whole.

```text
Catalogue
├── Phones
│   └── Android
│       ├── Pixel
│       └── Galaxy
└── Audio
```

```php
DB::table('categories')->where('title', 'Phones')->delete();

Category::fixTree();
```

```text
Catalogue
├── Audio
└── Android
    ├── Pixel
    └── Galaxy
```

## H05. Parents in a circle

"Phones" is in "Laptops", and "Laptops" is in "Phones". One of the two goes to the root, which opens the
circle. The rest keeps its parents.

```php
DB::table('categories')->where('title', 'Phones')->update(['parent_id' => $laptops->id]);
DB::table('categories')->where('title', 'Laptops')->update(['parent_id' => $phones->id]);

Category::fixTree();

(new HealthyChecker(Category::class))->isBroken();   // => false
$catalogue->refresh()->descendants()->count();       // => 6
$android->refresh()->parent;                         // => 'Phones'
```

## H06. One branch

When the damage is known to be in one branch, the rest of the tree does not have to be read.

```php
DB::table('categories')->where('title', 'Android')->update(['lvl' => 9]);

Category::query()->fixSubTree($phones);   // => 1
```

## H07. A node deleted through a query

The row is gone, its children have lost their parent, and there is a hole in the numbers.

```php
Category::query()->whereKey($phones->id)->delete();

(new HealthyChecker(Category::class))->isBroken();   // => true

Category::fixTree();
```

```text
Catalogue
├── Laptops
│   └── Gaming
├── Audio
├── Android
└── Apple
```

`$phones->delete()` would have done it right: [D10](./Deleting.md#d10-a-node-its-children-going-to-its-parent).

## H08. An empty table

```text
(no rows)
```

```php
(new HealthyChecker(Category::class))->isBroken();   // => false
Category::fixTree();                                 // => 0
```

## H09. Room made by hand

`makeGap()` shifts everything from a position on, for whoever writes the bounds on their own. The tree has a
hole until the room is taken.

<!-- broken -->

```text
Catalogue
├── Phones
└── Audio
```

```php
$audio->newNestedSetQuery()->treeCondition()->makeGap($audio->leftValue(), 2);

$phones->refresh()->leftValue();      // => 2
$audio->refresh()->leftValue();       // => 6
$catalogue->refresh()->rightValue();  // => 8
```

There is hardly a reason to: [Creating](./Creating.md) has a call for every place.

## H10. Every tree of the table

One count for each tree, by its id.

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
DB::table('menus')->where('title', 'Contacts')->update(['lvl' => 5]);

$fixed = Menu::fixMultiTree();

$fixed[$header->treeValue()];   // => 0
$fixed[$footer->treeValue()];   // => 1
```

## H11. A branch filed under another tree

A node belongs to the tree of its parents. Where the tree id says otherwise, it is the id that gets corrected.

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
DB::table('menus')->where('title', 'About')->update(['tree_id' => $footer->treeValue()]);

Menu::fixMultiTree();

$about->refresh()->treeValue() === $header->treeValue();   // => true
```

```text
Header
└── About
Footer
└── Contacts
```

## H12. A branch, through an object that is out of date

The object only says which branch. Where it is, is read from the row, and changes that are not saved stay with
the object.

```php
Category::make(['title' => 'New'])->prependTo($catalogue)->save();
DB::table('categories')->where('title', 'Android')->update(['lvl' => 9]);

$phones->title = 'Not saved yet';

Category::query()->fixSubTree($phones);   // => 1
$phones->isDirty('title');                // => true
```

## H13. Damage in which every number is used once

There is no hole and no number twice, and still it is no tree: "Phones" and "Audio" lie astride one another.
The check compares every node with its parent and its level with how deep it lies, so it finds this as well.

```text
Catalogue
├── Phones
└── Audio
```

```php
DB::table('categories')->where('title', 'Phones')->update(['lft' => 2, 'rgt' => 4]);
DB::table('categories')->where('title', 'Audio')->update(['lft' => 3, 'rgt' => 5]);

(new HealthyChecker(Category::class))->isBroken();   // => true

Category::fixTree();
```

```text
Catalogue
├── Phones
└── Audio
```

## S01. The columns of a tree, added and dropped

In a migration. [Database Migration](../Migration.md) has the whole of it.

```php
Schema::create('sections', static function (Blueprint $table) {
    $table->id();
    Migrate::columnsFromModel($table, Category::class);
});

Schema::hasColumns('sections', ['lft', 'rgt', 'lvl', 'parent_id']);   // => true

Schema::table('sections', static function (Blueprint $table) {
    (new Migrate((new Category())->getTreeBuilder(), $table))->dropColumns();
});

Schema::hasColumn('sections', 'lft');   // => false
```

## Past the package

The events of a model are what the package works by. Without them a tree is not kept, and these three show what
comes of it. They are here to be recognised, not to be followed.

## L01. A quiet delete

The row is gone and its place is not. The children, if there are any, have no parent.

```php
$android->deleteQuietly();

(new HealthyChecker(Category::class))->isBroken();   // => true

Category::fixTree();
```

```text
Catalogue
├── Phones
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## L02. A quiet change of the parent

The column changes, the node stays where it was. The repair goes by the column.

```php
$android->parent_id = $audio->id;
$android->saveQuietly();

$audio->refresh()->descendants()->count();   // => 0

Category::fixTree();

$audio->refresh()->descendants;   // => ['Android']
```

## L03. A quiet create

The database does not take a node without its bounds, so nothing is harmed. A seeder that uses
`WithoutModelEvents` ends here.

```php
Category::make(['title' => 'Tablets'])->appendTo($catalogue)->saveQuietly();   // throws QueryException
```

## Related

- [Health Checks and Fixing](../HealthAndFix.md) — the checks one by one
- [Troubleshooting](../Troubleshooting.md) — from a symptom to its cause
- [Limitations](../Limitations.md) — what else goes past the package
- [All use cases](./README.md)
