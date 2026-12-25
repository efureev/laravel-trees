# Use Cases

Whole scenarios, end to end, each with what it costs in statements. For a single call and what comes of it see
[every use case, one by one](./use-cases/README.md).

| Scenario | Shape | Key type |
|---|---|---|
| [Product catalogue](#product-catalogue) | single tree | integer |
| [One tree per tenant](#one-tree-per-tenant) | multi-tree | integer |
| [Org chart across legal entities](#org-chart-across-legal-entities) | multi-tree | UUID |
| [Navigation menu](#navigation-menu) | either | any |
| [Search results with context](#search-results-with-context) | either | any |
| [Archive](#archive) | either | any |
| [Comments under a post](#comments-under-a-post) | multi-tree | integer |
| [Drag and drop](#drag-and-drop) | either | any |
| [A select list](#a-select-list) | either | any |
| [Goods of a section and everything below it](#goods-of-a-section-and-everything-below-it) | either | any |
| [Settings inherited from above](#settings-inherited-from-above) | either | any |
| [Copying a branch](#copying-a-branch) | either | any |
| [In step with another system](#in-step-with-another-system) | either | any |
| [A nightly check](#a-nightly-check) | either | any |

---

## Product catalogue

One tree, integer keys — the default shape.

```php
class Category extends Model
{
    use UseTree;
}
```

```php
$root = Category::make(['title' => 'Catalogue']);
$root->makeRoot()->save();

$shoes = Category::make(['title' => 'Shoes']);
$shoes->appendTo($root)->save();
```

Reading a section with everything under it, at any depth:

```php
$shoes->descendants()->get();
```

Moving a whole section elsewhere — the subtree follows:

```php
$shoes->appendTo($clothing)->save();
```

**What it costs.** Reading a section: 1 statement. Adding a category: 3. Moving a section: 5,
plus a bound shift across the rows after it.

---

## One tree per tenant

Every tenant gets an independent tree in the same table. Bounds repeat across tenants — each
tree numbers from 1 — and the tree column is what keeps them apart.

```php
class Category extends Model
{
    use UseTree;

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti();
    }
}
```

A root created for a tenant starts a new tree. Either let the id be generated, or pin it to the
tenant's own id:

```php
Category::make(['title' => 'Catalogue'])->setTree($tenantId)->makeRoot()->save();
```

Everything below that root inherits the tree, and every query the package builds is scoped by it
automatically. To scope a query of your own:

```php
Category::query()->byTree($tenantId)->get();
```

> [!WARNING]
> Bounds alone do not separate tenants — two tenants' trees hold the same numbers. Never build a
> raw bound query without the tree column.

**What it costs.** The same as a single tree; the tree column is an equality check on the
leading column of every index.

---

## Org chart across legal entities

UUID keys, one tree per legal entity, people and units moving between them.

```php
class Unit extends Model
{
    use UseTree, HasUuids {
        HasUuids::uniqueIds insteadof UseTree;
    }

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti()
            ->setAttribute(Attribute::make(AttributeType::Tree, FieldType::UUID));
    }
}
```

Moving a department to another entity takes its people with it, and the tree column travels
along with the subtree:

```php
$department->appendTo($otherEntityRoot)->save();
```

Spinning a department off into an entity of its own:

```php
$department->makeRoot()->save();
```

The department becomes a root, its subtree comes along, and the gap it left is closed. See
[Managing Nodes](./ManagingNodes.md#promote-a-node-to-a-root).

**What it costs.** Either move is 5 statements. The generated tree id is a UUID v7, so it sorts
by creation time.

---

## Navigation menu

A menu needs two levels, not the whole tree. Cut the depth in the query rather than in PHP:

```php
$menu = Category::query()
    ->byTree($tenantId)
    ->toLevel(1)          // root and its children
    ->defaultOrder()
    ->get()
    ->toTree();
```

`toTree()` links the nodes in memory and issues no query of its own, so the menu is **one**
statement in total.

```php
foreach ($menu as $root) {
    foreach ($root->children as $child) {
        // ...
    }
}
```

> [!WARNING]
> Reading `$node->children` on a collection you did not pass through `toTree()` costs a query
> per node. That is the N+1 of this package.

**What it costs.** 1 statement, whatever the menu's width.

---

## Search results with context

A search returns scattered deep nodes. On their own they mean nothing — the user needs the path
above each one.

```php
$found = Category::query()->where('title', 'like', "%$term%")->get();

$withContext = $found->toBreadcrumbs();
```

`toBreadcrumbs()` pulls in the ancestors missing from the result and links everything up, so the
chain from the root is walkable:

```php
$root = $withContext->first();
$root->children->first()->title;   // the next step down
```

**What it costs.** 1 statement for the search, **1** for all the missing ancestors together —
however many results are missing them.

---

## Archive

Nodes are hidden rather than removed, and can come back.

```php
class Category extends Model
{
    use UseTree;
    use SoftDeletes;
}
```

```php
$node->delete();                 // hidden, still holds its place in the tree
$node->restore();                // back
```

The node keeps its bounds while trashed, which is what makes the restore exact. Restoring
something deep usually means restoring the path to it as well, or nothing can navigate there:

```php
Category::withTrashed()->find($id)->restoreWithParents();
```

Reading around the archive:

```php
$node->descendants()->count();                 // living only
$node->descendants()->withTrashed()->count();  // including archived
```

**What it costs.** A soft delete is a single `UPDATE` and renumbers nothing — cheaper than a
hard delete. See [Soft Deletes](./SoftDeletes.md).

---

## Comments under a post

One tree for each post, and the id of the post is the id of the tree. The root is made together with the post and
never shown; it is what the first comments hang on.

<!-- model: Comment -->

```text
(no rows)
```

```php
class Comment extends Model
{
    use UseTree;

    protected $fillable = ['body'];

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti();
    }
}
```

```php
$postId = 42;

$root = Comment::make(['body' => '']);
$root->setTree($postId)->makeRoot()->save();

$first = $root->children()->create(['body' => 'Great post!']);
$first->children()->create(['body' => 'Thank you.']);
$root->children()->create(['body' => 'What about 8.6?']);
```

The whole thread in the order it is read, with the depth to indent by:

```php
Comment::byTree($postId)
    ->notRoot()
    ->defaultOrder()
    ->get()
    ->map(static fn(Comment $comment) => str_repeat('> ', $comment->levelValue() - 1) . $comment->body)
    ->all();   // => ['Great post!', '> Thank you.', 'What about 8.6?']
```

Newest first is `prependTo($root)` instead of `children()->create()`.

**What it costs.** Reading a thread: 1 statement. A comment: 3, and only the rows of that post are renumbered. A
tree for each post is what keeps a busy site from renumbering all the comments it has.

---

## Drag and drop

The browser sends the node, its new parent, and the sibling it was dropped in front of, if there is one.

<!-- model: Category -->

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

```php
$drop = static fn(int $id, int $parentId, ?int $beforeId) => DB::transaction(
    static function () use ($id, $parentId, $beforeId): void {
        Category::root()->lockForUpdate()->first();

        $node = Category::findOrFail($id);

        $beforeId === null
            ? $node->appendTo(Category::findOrFail($parentId))
            : $node->insertBefore(Category::findOrFail($beforeId));

        $node->forceSave();
    }
);

$drop($audio->id, $catalogue->id, $phones->id);
$drop($android->id, $audio->id, null);
```

```text
Catalogue
├── Audio
│   └── Android
└── Phones
    └── Apple
```

`forceSave()` because the parent may stay the same, see
[M08](./use-cases/Moving.md#m08-to-another-place-under-the-same-parent). The lock is for two editors at once, see
[Transactions](./Transactions.md#two-writers-at-once). A node dropped into its own branch raises an exception, and
nothing is written.

**What it costs.** 5 statements for the move, 3 for the lock and the two nodes.

---

## A select list

Options with an indent, in the order of the tree:

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

```php
$label = static fn(Category $node) => str_repeat('– ', $node->levelValue()) . $node->title;

Category::query()
    ->defaultOrder()
    ->get()
    ->map($label)
    ->all();   // => ['Catalogue', '– Phones', '– – Android', '– – Apple', '– Audio']
```

To choose a new parent for "Phones", leave out the node and everything below it. It can not go there:

```php
Category::query()
    ->whereDescendantOf($phones, not: true, andSelf: true)
    ->defaultOrder()
    ->get()
    ->map($label)
    ->all();   // => ['Catalogue', '– Audio']
```

**What it costs.** 1 statement.

---

## Goods of a section and everything below it

The nodes are categories, the goods hang on them with an ordinary foreign key.

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

```php
Product::insert([
    ['title' => 'Pixel', 'category_id' => $android->id],
    ['title' => 'iPhone', 'category_id' => $apple->id],
    ['title' => 'Phone case', 'category_id' => $phones->id],
    ['title' => 'Speaker', 'category_id' => $audio->id],
]);

Product::query()
    ->whereIn('category_id', Category::query()->whereDescendantOf($phones, andSelf: true)->select('id'))
    ->orderBy('id')
    ->get();   // => ['Pixel', 'iPhone', 'Phone case']
```

The number of goods in every section, those further down included. A node is in a section when its bounds are
inside the bounds of the section, so one join does it:

```php
DB::table('categories as section')
    ->join('categories as node', static fn($join) => $join
        ->whereColumn('node.lft', '>=', 'section.lft')
        ->whereColumn('node.rgt', '<=', 'section.rgt'))
    ->join('products', 'products.category_id', '=', 'node.id')
    ->where('section.lvl', 1)
    ->groupBy('section.title')
    ->orderBy('section.title')
    ->selectRaw('section.title, count(*) as total')
    ->pluck('total', 'title')
    ->all();   // => ['Audio' => 1, 'Phones' => 3]
```

With many trees in the table join on the tree column as well: the bounds of two trees are the same numbers.

**What it costs.** 1 statement each.

---

## Settings inherited from above

Access rights, a template, a tax rate: a node without a value of its own has the one of the closest node above.

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

```php
$catalogue->update(['access' => 'everybody']);
$phones->update(['access' => 'staff']);

$access = static fn(Category $node) => Category::parentsByModelId($node->id, andSelf: true)
    ->whereNotNull('access')
    ->defaultOrder(SORT_DESC)
    ->value('access');

$access($android);   // => 'staff'
$access($audio);     // => 'everybody'
```

**What it costs.** 1 statement for a node. For a whole tree read it once, `toTree()`, and pass the value down.

---

## Copying a branch

`replicate()` copies one node. A branch is copied from the top down, which is the order `descendants()` has:

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
```

```php
$copyTo = static fn(Category $source, Category $parent): Category => DB::transaction(
    static function () use ($source, $parent): Category {
        $branch = $source->descendants()->get();
        $copy   = $source->replicate()->appendTo($parent);
        $copy->save();

        $copies = [$source->id => $copy];

        foreach ($branch as $node) {
            $copies[$node->id] = $node->replicate()->appendTo($copies[$node->parent_id]);
            $copies[$node->id]->save();
        }

        return $copy;
    }
);

$copyTo($phones, $audio);
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Audio
    └── Phones
        ├── Android
        └── Apple
```

The branch is read before the first copy is written, so it may even be copied into itself. A unique column has to be
left out: `replicate(['slug'])`.

**What it costs.** 1 statement to read the branch, 3 for each node of it.

---

## In step with another system

A supplier sends the whole tree every night: codes, titles, and the code of the parent. The parents come first.

```text
(no rows)
```

```php
$root = Category::make(['title' => 'Catalogue', 'slug' => 'root']);
$root->makeRoot()->save();

$synchronize = static fn(array $lines) => DB::transaction(static function () use ($lines): void {
    foreach ($lines as [$slug, $title, $parent]) {
        Category::updateOrCreate(
            ['slug' => $slug],
            ['title' => $title, 'parent_id' => Category::query()->where('slug', $parent)->value('id')]
        );
    }

    Category::query()
        ->notRoot()
        ->whereNotIn('slug', array_column($lines, 0))
        ->get()
        ->each(static fn(Category $node) => $node->delete());
});

$synchronize([
    ['ph', 'Phones', 'root'],
    ['an', 'Android', 'ph'],
    ['au', 'Audio', 'root'],
]);
```

```text
Catalogue
├── Phones
│   └── Android
└── Audio
```

The next night "Phones" is gone, "Android" has moved and "Audio" has a new name:

```php
$synchronize([
    ['au', 'Sound', 'root'],
    ['an', 'Android', 'au'],
]);
```

```text
Catalogue
└── Sound
    └── Android
```

A line that brings nothing new writes nothing. The first import of a large tree is faster with
[bulk inserts and a repair](./use-cases/Repairing.md#h03-an-import-that-has-the-parent-links-alone).

---

## A nightly check

A tree breaks in silence, when somebody writes past the package. Let the application tell you, in
`routes/console.php`:

```php
Schedule::call(static function (): void {
    $checker = new HealthyChecker(Category::class);

    if ($checker->isBroken()) {
        Log::critical('The tree of the categories is broken.', $checker->check());
    }
})->daily();
```

[Health Checks and Fixing](./HealthAndFix.md) tells what the numbers mean, and how to repair.

---

## Related

- [Every use case, one by one](./use-cases/README.md) — a call, the tree before and the tree after
- [Quick Start](./QuickStart.md) — the shortest path to a working tree
- [Performance](./Performance.md) — where the statements above come from
- [Limitations](./Limitations.md) — what none of these scenarios can do
