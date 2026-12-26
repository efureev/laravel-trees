# Models of Your Own: Use Cases

What a model may change about the package, and what it may do on its own without harm to the tree.
[Advanced Tree Configuration](../AdvancedTreeConfig.md) and
[Managing Nodes](../ManagingNodes.md#changing-what-a-delete-does) explain the settings.

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$phones` is "Phones". Classes that are not imported come from the package or from Laravel.

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## K01. Children of a deleted node, dealt with your way

A `ChildrenHandler` decides what `delete()` does to the children. This one removes them; one that throws keeps
the node, see [K04](#k04-a-node-with-children-is-not-deleted).

```php
use Fureev\Trees\Strategy\ChildrenHandler;

class DeleteTheChildren implements ChildrenHandler
{
    public function handle(Model $model): void
    {
        $model->children()->get()->each->deleteWithChildren();
    }
}

class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected static function buildTree(): Builder
    {
        return Builder::default()->setChildrenHandlerOnDelete(DeleteTheChildren::class);
    }
}
```

```php
$phones->delete();
```

```text
Catalogue
├── Laptops
│   └── Gaming
└── Audio
```

It runs when every `deleting` listener has agreed, and only for a node with children.

## K02. A branch deleted your way

A `DeleteStrategy` does the work of `deleteWithChildren()`. The goods of the branch have to go first here, or
their foreign key would refuse the delete.

```php
use Fureev\Trees\Strategy\DeleteStrategy;
use Fureev\Trees\Strategy\DeleteWithChildren;

class DeleteWithProducts implements DeleteStrategy
{
    public function handle(Model $model, bool $forceDelete): mixed
    {
        $branch = $model->newQuery()->whereDescendantOf($model, andSelf: true)->select('id');

        Product::query()->whereIn('category_id', $branch)->delete();

        return (new DeleteWithChildren())->handle($model, $forceDelete);
    }
}

class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected static function buildTree(): Builder
    {
        return Builder::default()->setDeleterWithChildren(DeleteWithProducts::class);
    }
}
```

```php
Product::create(['title' => 'Pixel', 'category_id' => $android->id]);
Product::create(['title' => 'Speaker', 'category_id' => $audio->id]);

$phones->deleteWithChildren();

Product::query()->pluck('title');   // => ['Speaker']
```

```text
Catalogue
├── Laptops
│   └── Gaming
└── Audio
```

## K03. A strategy that is not one

A class that does not implement the interface is found out by the first delete, before a row is written. The
same goes for a generator of tree ids.

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected static function buildTree(): Builder
    {
        return Builder::default()->setDeleterWithChildren(Product::class);
    }
}
```

```php
$phones->deleteWithChildren();   // throws Exception
```

## K04. A node with children is not deleted

`onDeletingNodeHasChildren()` is called ahead of the delete, when there are children.

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected function onDeletingNodeHasChildren(): void
    {
        throw new DeletedNodeHasChildrenException($this);
    }
}
```

```php
$phones->delete();   // throws DeletedNodeHasChildrenException
$audio->delete();    // => true
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
└── Laptops
    └── Gaming
```

## K05. A plain save that creates the root

For code that can not call `makeRoot()`: a factory, an admin panel that saves models on its own.

```text
(no rows)
```

```php
$node = Category::make(['title' => 'Catalogue']);
$node->_setRoot = true;
$node->save();   // => true
```

```text
Catalogue
```

The attribute never reaches the database.

## K06. A restore of your own

`$customRestoreWithDescendantsFn` and `$customRestoreWithParentsFn` take the place of what the package does.
Declare them again in the model, or they are shared by every model that inherits them.

<!-- model: Page -->

```text
Handbook
└── Onboarding (trashed)
    ├── First day (trashed)
    └── Equipment (trashed)
```

```php
class Page extends Model
{
    use SoftDeletes;
    use UseTree;

    protected $fillable = ['title'];

    protected static ?\Closure $customRestoreWithDescendantsFn = null;
    protected static ?\Closure $customRestoreWithParentsFn = null;

    protected static function booted(): void
    {
        // Back to work, but not to the readers: an editor publishes the pages one by one.
        static::$customRestoreWithDescendantsFn = static fn(self $page) => $page->newNestedSetQuery()
            ->descendantsQuery(null, true)
            ->update(['deleted_at' => null, 'access' => 'draft']);
    }
}
```

```php
$onboarding->restoreWithDescendants();

$equipment->refresh()->access;   // => 'draft'
```

```text
Handbook
└── Onboarding
    ├── First day
    └── Equipment
```

## K07. Many trees, and ids that the application gives

Without a generator nothing starts a tree by accident.

<!-- model: Menu -->

```text
(no rows)
```

```php
class Menu extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti();
    }

    protected function treeIdGenerator(): ?string
    {
        return null;
    }
}
```

```php
Menu::make(['title' => 'Header'])->makeRoot()->save();               // throws TreeNeedValueException
Menu::make(['title' => 'Header'])->setTree(42)->makeRoot()->save();  // => true
```

A generator of your own implements `Fureev\Trees\Contracts\GeneratorTreeIdContract`, and `treeIdGenerator()`
returns its name.

## K08. Trees narrowed by attributes

`getScopeAttributes()` names columns whose values on the node are added to every query the package builds from
it. This is for a column that is the same all over a tree: a tenant, a language, a type.

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title', 'access'];

    protected function getScopeAttributes(): array
    {
        return ['access'];
    }
}
```

```php
Category::query()->update(['access' => 'shop']);

str_contains($phones->refresh()->newNestedSetQuery()->toSql(), '"access" = ?');   // => true
$phones->descendants()->get();                                                    // => ['Android', 'Apple']
```

A column that differs inside one tree would hide some of its nodes from the writes. See
[Limitations](../Limitations.md#a-global-scope-hides-nodes-from-writes).

## K09. A model on another connection

Every statement goes over the connection of the model, whichever is the default. A transaction has to be opened
there as well.

```php
class Category extends Model
{
    use UseTree;

    protected $connection = 'tenant';
}

DB::connection('tenant')->transaction(static fn() => $phones->appendTo($audio)->save());
```

Pass the model rather than its name to the check when the connection was set at run time:
`new HealthyChecker($node)`.

## K10. A delete that cascades through the models

Every node below is deleted by its own model, with its own events. A listener in `booted()` does it, see
[E05](./Listeners.md#e05-a-listener-that-deletes-the-children-first), and so does a `ChildrenHandler`, see
[K01](#k01-children-of-a-deleted-node-dealt-with-your-way).

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    public static array $deleted = [];

    protected static function booted(): void
    {
        static::deleting(static function (self $node) {
            $node->children()->get()->each->delete();
        });

        static::deleted(static function (self $node) {
            static::$deleted[] = $node->title;
        });
    }
}
```

```php
$phones->delete();

Category::$deleted;   // => ['Android', 'Apple', 'Phones']
```

## K11. Two writers at once

Two requests that change one tree at the same moment may read the same bounds, and both write by them. Let the
second one wait: lock the root, inside the transaction and before the write.

```php
DB::transaction(static function () use ($android, $audio) {
    Category::root()->lockForUpdate()->first();

    $android->appendTo($audio)->save();
});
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

A transaction alone is not enough. [Transactions](../Transactions.md#two-writers-at-once) tells why, and what to
lock when there are many trees.

## K12. Large and deep trees

The number of statements does not grow with the tree: an insert into a tree of a hundred thousand nodes takes
three. The number of rows does, see [Performance](../Performance.md). The suite runs on a million nodes in ten
trees, and on a chain of a thousand levels.

## K13. A model that writes its row its own way

An optimistic lock: the update goes through only when the row still has the version that was read. The package
follows what was written. No row, no move.

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected function setKeysForSaveQuery($query)
    {
        return parent::setKeysForSaveQuery($query)->where('version', $this->getOriginal('version', 0));
    }

    protected static function booted(): void
    {
        static::updating(static function (self $node) {
            $node->version++;
        });
    }
}
```

```php
$mine   = Category::find($phones->id);
$theirs = Category::find($phones->id);

$theirs->update(['title' => 'Smartphones']);
$mine->appendTo($audio)->save();
```

```text
Catalogue
├── Smartphones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

A model that overrides `performUpdate()` or `performDeleteOnModel()` is followed in the same way. A delete reads the
node again before anything else, so a version never keeps it from going; a condition on what the row holds now does.
[Limitations](../Limitations.md#a-row-the-model-writes-itself-is-seen-too-late) has the
few things that do not work with statements of your own.

## K14. A listener called ahead of the package's

A listener registered in `booting()`, or by a trait that is named before `UseTree`, is called first. It may do
all that is on the page of [listeners](./Listeners.md).

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected static function booting(): void
    {
        static::creating(static function (self $node) {
            if ($node->title === 'Tablets') {
                static::make(['title' => 'New'])->prependTo(static::root()->first())->save();
            }
        });
    }
}
```

```php
Category::make(['title' => 'Tablets'])->insertBefore($phones)->save();
```

```text
Catalogue
├── New
├── Tablets
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

Return `false` or nothing from it. See [Events](../Events.md#what-a-listener-returns).

## K15. The database refuses, with no transaction around

A unique index refuses a new node, or a foreign key refuses a delete. The package has made room for the node, or
moved the children, by then. It takes that back and passes the exception on. Every node is where it was; those that
had to move meanwhile have a new `updated_at`, as after
[any renumbering](../Limitations.md#a-write-stamps-every-node-it-shifts).

<!-- stamped -->

```php
Product::create(['title' => 'Phone case', 'category_id' => $phones->id]);

$phones->delete();   // throws QueryException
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

## K16. Nodes with changes that are not saved

The target of a move is read again before the write. What was changed on the object is still there afterwards, and
still not saved.

```php
$audio->title = 'Sound';
$phones->appendTo($audio)->save();

$audio->isDirty('title');   // => true
$audio->rightValue();       // => 13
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

## K17. Reads that go to a replica

What a write rests on is asked of the server that is written to, whatever the replica says. Your own reads right
after a write may still be behind: set `sticky` in `config/database.php`.

## K18. What the migration makes

The columns of the tree and three indexes, on a table in a schema of its own as well.

```php
class Category extends Model
{
    use UseTree;

    protected $table = 'shop.categories';
}

Schema::create('shop.categories', static function (Blueprint $table) {
    $table->id();
    $table->string('title');

    Migrate::columnsFromModel($table, Category::class);
});
```

[Database Migration](../Migration.md) lists the columns and the indexes.

## K19. A table that has rows already

Add the columns with a default, repair, take the default away:
[Adding a tree to an existing table](../Migration.md#adding-a-tree-to-an-existing-table).

## K20. Keys other than an integer

The parent column takes the type of the key, however the model declares it.

```php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Category extends Model
{
    use UseTree, HasUuids {
        HasUuids::uniqueIds insteadof UseTree;
    }
}
```

[Key types](../AdvancedTreeConfig.md#key-types) covers ULID, a string of your own making, and a public UUID next to
an integer key.

## K21. Two roots in one tree

Versions before 7.1 let a second root into a tree. Give one of the two a tree of its own; what is below it goes
along.

<!-- model: Menu -->

```text
Header
└── About
Footer
└── Contacts
```

```php
DB::table('menus')->update(['tree_id' => 1]);

Menu::fixMultiTree();

array_filter((new HealthyChecker(Menu::class))->check());   // => ['RootCheck' => 1]

Menu::query()->where('title', 'Footer')->first()->setTree(2)->save();
```

```text
Header
└── About
Footer
└── Contacts
```

## K22. A model with an order and counts of its own

A global scope that sorts, `$withCount`, a prefix of the tables: none of them gets in the way of a check, a repair
or a write.

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title'];

    protected $withCount = ['products'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope('alphabet', static fn($query) => $query->orderBy('title'));
    }
}
```

```php
DB::table('categories')->where('title', 'Gaming')->update(['lvl' => 9]);

Category::fixTree();                 // => 1
$phones->appendTo($audio)->save();   // => true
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

Do not put `children` into `$withCount` or `$with`: Eloquent would go round in circles, with this package or
without. Name it in the query, `withCount('children')`.

## K23. Rows that a write has no business with

They are not written, not even with the values they have. An insert touches what comes after the new node and what
it is in. A move touches what lies between the old place and the new one. A save that is not about the tree is one
statement for one row.

## K24. What a restore or a branch delete tells

`deleteWithChildren()` removes the branch in one statement, so `deleting` and `deleted` are fired for the node it
was called on, not for those below. The object knows that it is gone.

```php
$heard = [];

Category::deleted(static function (Category $node) use (&$heard) {
    $heard[] = $node->title;
});

$phones->deleteWithChildren();

$heard;            // => ['Phones']
$phones->exists;   // => false
```

A restore is the same: `restoring` and `restored` for the node, once, and the object is as good as one just read.
To hear of every node, delete them one by one: [K10](#k10-a-delete-that-cascades-through-the-models).

## K25. A form that sends the parent the row has already

Somebody has moved the node since the form was opened, to the very parent the form asks for. That is no move, and
the node keeps the place it was given there.

```php
Category::find($gaming->id)->insertBefore(Category::find($apple->id))->save();

$gaming->update(['parent_id' => $phones->id]);
```

```text
Catalogue
├── Phones
│   ├── Android
│   ├── Gaming
│   └── Apple
├── Laptops
└── Audio
```

## K26. A root written with `saveOrIgnore()`

<!-- model: Menu -->

```text
(no rows)
```

```php
Menu::make(['title' => 'Header'])->setTree(7)->makeRoot()->saveOrIgnore();   // => true

Menu::root()->first()->treeValue();   // => 7
```

## K27. A counter raised amid a save

`increment()` in a listener writes its own column. The move that is under way is made by the save, once.

```php
Category::saving(static function (Category $node) {
    if ($node->exists) {
        $node->increment('version');
    }
});

$phones->appendTo($audio)->save();

$phones->refresh()->version;   // => 1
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

## K28. A transaction that is run again

`DB::transaction($callback, 3)` runs the callback again after a deadlock. The rows are back by then, and the
objects are the ones the first attempt has worked with. The second attempt does the same as the first.

```php
DB::transaction(static function () use ($phones, $audio, $laptops) {
    $phones->appendTo($audio)->save();
    $laptops->deleteWithChildren();
}, 3);
```

```text
Catalogue
└── Audio
    └── Phones
        ├── Android
        └── Apple
```

## K29. A tree started by a listener while a node becomes a root

Both ask for a new tree at the same moment, and each gets one.

<!-- model: Menu -->

```text
Header
└── Products
    └── Sale
```

```php
Menu::updating(static function (Menu $node) {
    Menu::make(['title' => 'Log'])->makeRoot()->save();
});

$products->makeRoot()->save();

Menu::root()->pluck('tree_id')->unique()->count();   // => 3
```

When the tree was named with `setTree()` and the listener takes it first, the move is refused.

## K30. All of it together

Where a node goes, how the model writes its row and what a listener does meanwhile: the suite runs every
combination and numbers the whole table from scratch after each.

## Related

- [Advanced Tree Configuration](../AdvancedTreeConfig.md) — columns, keys, tree ids
- [Managing Nodes](../ManagingNodes.md#changing-what-a-delete-does) — the strategies
- [Listeners](./Listeners.md) — what a listener may do
- [All use cases](./README.md)
