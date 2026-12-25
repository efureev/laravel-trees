# Listeners and Transactions: Use Cases

What a listener of your own may do while a node is written, and what becomes of the tree when the write is
called off, refused or taken back. [Events](../Events.md) and [Transactions](../Transactions.md) explain the
rules.

The examples start from this tree, unless they show another. The variables are its nodes, just read:
`$phones` is "Phones". The listeners belong into `booted()` of the model or into an observer; here they are
registered in place to keep the example in one piece.

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
```

## E01. An insert called off

A listener that returns `false` stops the save. The tree has not been touched by then, and the node remembers
where it was to go.

```php
Category::creating(static function (Category $node) {
    if (trim($node->title) === '') {
        return false;
    }
});

$tablets = Category::make(['title' => ' ']);
$tablets->insertAfter($phones)->save();   // => false

$tablets->title = 'Tablets';
$tablets->save();   // => true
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

## E02. A move called off

`isDirty('parent_id')` tells a move to another parent from any other change.

```php
Category::updating(static function (Category $node) {
    if ($node->is_protected && $node->isDirty('parent_id')) {
        return false;
    }
});

$phones->update(['is_protected' => true]);   // => true
$phones->appendTo($audio)->save();           // => false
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

The move stays with the object, even after `refresh()`, and the next `save()` tries again. To let go of it, read
the node anew:

```php
$phones->fresh()->update(['title' => 'Smartphones']);   // => true
```

## E03. A delete called off

The children are still where they were, and so is everything else.

```php
Category::deleting(static function (Category $node) {
    if ($node->is_protected) {
        return false;
    }
});

$phones->update(['is_protected' => true]);

$phones->delete();               // => false
$phones->deleteWithChildren();   // => false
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

`deleteWithChildren()` asks for the node alone, not for the nodes below it. To look after them, check
`$node->descendants()->where('is_protected', true)->exists()` as well.

## E04. A listener that throws

The same as `false`, with a reason that reaches the caller.

```php
Category::deleting(static function (Category $node) {
    throw_if($node->is_protected, \DomainException::class, "$node->title is protected.");
});

$phones->update(['is_protected' => true]);

$phones->delete();   // throws \DomainException
```

## E05. A listener that deletes the children first

By default the children of a deleted node go to its parent. Here they go with it, each through its own model, so
that every one of them has its events.

```php
Category::deleting(static function (Category $node) {
    $node->children()->get()->each->delete();
});

$phones->delete();
```

```text
Catalogue
├── Laptops
│   └── Gaming
└── Audio
```

`deleteWithChildren()` does it in one statement, without the events of the nodes below.

## E06. A listener that changes the tree while a node is added

It may add nodes, and even move the one the new node is to stand beside. The place is worked out after the
listeners are done.

```php
Category::creating(static function (Category $node) use ($laptops, $gaming) {
    if ($node->title === 'Office') {
        Category::make(['title' => 'New'])->prependTo($laptops)->save();
        $gaming->insertAfter($laptops)->save();
    }
});

Category::make(['title' => 'Office'])->insertAfter($gaming)->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── New
├── Gaming
├── Office
└── Audio
```

## E07. A listener that adds a node while another is moved

```php
Category::updating(static function (Category $node) use ($catalogue) {
    if ($node->title === 'Android') {
        Category::make(['title' => 'Moved lately'])->prependTo($catalogue)->save();
    }
});

$android->appendTo($audio)->save();
```

```text
Catalogue
├── Moved lately
├── Phones
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
    └── Android
```

## E08. A listener that adds a node while another is deleted

A child given to the node at the last moment is handed over with the others.

```php
Category::deleting(static function (Category $node) {
    if ($node->title === 'Phones') {
        Category::make(['title' => 'Other phones'])->appendTo($node)->save();
    }
});

$phones->delete();
```

```text
Catalogue
├── Android
├── Apple
├── Other phones
├── Laptops
│   └── Gaming
└── Audio
```

## E09. A row the database ignores

`saveOrIgnore()` skips a row that would break a unique index. No room is left for it in the tree.

```php
Category::make(['title' => 'Audio', 'slug' => 'audio'])->appendTo($catalogue)->saveOrIgnore();   // => true
Category::make(['title' => 'Sound', 'slug' => 'audio'])->appendTo($phones)->saveOrIgnore();      // => false
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
├── Audio
└── Audio
```

## E10. A transaction rolled back

The tree is what it was. The object still believes it has moved, but the next write goes by the row.

```php
DB::beginTransaction();

$phones->appendTo($audio)->save();
$laptops->deleteWithChildren();

DB::rollBack();

$phones->insertAfter($audio)->forceSave();
```

```text
Catalogue
├── Laptops
│   └── Gaming
├── Audio
└── Phones
    ├── Android
    └── Apple
```

## E11. A row the database refuses

`saveOrFail()` opens a transaction of its own around the save.

```php
$audio->update(['slug' => 'audio']);

$sound = Category::make(['title' => 'Sound', 'slug' => 'audio']);

$sound->appendTo($catalogue)->saveOrFail();   // throws UniqueConstraintViolationException
```

## E12. A listener that saves the node once more

A slug made of the key, which is not known before the insert.

```php
Category::created(static function (Category $node) {
    $node->slug = "$node->id-" . str($node->title)->slug();
    $node->save();
});

$tablets = Category::make(['title' => 'Tablets']);
$tablets->insertBefore($laptops)->save();

$tablets->fresh()->slug === "$tablets->id-tablets";   // => true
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

The second save does not repeat the first: the node stays where it was put.

## E13. A listener that saves the node that is being deleted

To leave a note for a trigger or for an audit trail.

```php
Category::deleting(static function (Category $node) {
    $node->access = 'removed by an editor';
    $node->save();
});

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

## E14. A listener that chooses the parent

What it writes to `parent_id` has the last word, over `appendTo()` as well.

```php
Category::creating(static function (Category $node) use ($audio) {
    if (str_contains($node->title, 'speaker')) {
        $node->parent_id = $audio->id;
    }
});

Category::make(['title' => 'Smart speaker'])->appendTo($phones)->save();
```

```text
Catalogue
├── Phones
│   ├── Android
│   └── Apple
├── Laptops
│   └── Gaming
└── Audio
    └── Smart speaker
```

A parent that does not exist, or lies below the node, is refused like any other.

## E15. A node whose delete was called off is saved afterwards

Nothing of the delete is left on the object. The children stay with it.

```php
Category::deleting(static fn(Category $node) => $node->is_protected ? false : null);

$phones->update(['is_protected' => true]);
$phones->forceDelete();   // => false

$phones->update(['title' => 'Smartphones']);   // => true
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

## E16. A counter raised after a move that was called off

`increment()` writes its column and nothing else. The move is not carried out behind the back of the listener
that has refused it.

```php
$isFrozen = true;

Category::updating(static function () use (&$isFrozen) {
    return $isFrozen ? false : null;
});

$phones->appendTo($audio)->save();   // => false

$isFrozen = false;

$phones->increment('views');   // => 1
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

`increment()` fires `updating` too, and the new parent is still on the object: a listener that asks
`isDirty('parent_id')` refuses the counter as well. Raise it on `$phones->fresh()` then.

## E17. A listener that adds a node to the tree another one is leaving

<!-- model: Menu -->

```text
Header
├── Products
│   └── Sale
└── About
```

```php
Menu::updating(static function (Menu $node) use ($header) {
    if ($node->title === 'Products') {
        Menu::make(['title' => 'All products'])->prependTo($header)->save();
    }
});

$products->makeRoot()->save();
```

```text
Header
├── All products
└── About
Products
└── Sale
```

## E18. A listener that gives a new node its tree, or its parent

A site, a language or a tenant that the application knows from the request.

<!-- model: Menu -->

```text
(no rows)
```

```php
Menu::creating(static function (Menu $node) {
    $node->tree_id = 42;
});

Menu::create(['title' => 'Header']);

Menu::root()->first()->treeValue();   // => 42
Menu::create(['title' => 'Footer']);   // throws UniqueRootException
```

Setting `parent_id` there makes a node with no place a child of that parent.

## E19. A listener that starts a tree while another is started

Each gets an id of its own, though both were asked for at the same moment.

<!-- model: Menu -->

```text
Header
```

```php
Menu::creating(static function (Menu $node) {
    if ($node->title === 'Footer') {
        Menu::make(['title' => 'Footer, mobile'])->makeRoot()->save();
    }
});

Menu::make(['title' => 'Footer'])->makeRoot()->save();

Menu::root()->pluck('tree_id')->unique()->count();   // => 3
```

## Related

- [Events](../Events.md) — which events there are, and when
- [Transactions](../Transactions.md) — rolling back, retrying, two writers at once
- [Models of your own](./OwnModels.md) — listeners in `booting()`, cascades, optimistic locks
- [All use cases](./README.md)
