# Use Cases, One by One

Everything you can do to a tree: when you need it, the code, and the tree that comes of it. What is refused is here
as well, with the exception it raises.

An example that shows what comes of it, a tree or a value, is run by the test suite on PHP 8.5 and 8.6 and compared
with the page. That is all of them but a few under [Models of Your Own](./OwnModels.md), which need a second database
or a table of another kind.

| Page | What is in it | Cases |
|---|---|---|
| [Creating](./Creating.md) | roots, children, siblings, in bulk, copies | C01 – C23 |
| [Moving](./Moving.md) | inside a tree, to another tree, to be a root | M01 – M28 |
| [Deleting](./Deleting.md) | a node, a branch, a tree, and what becomes of the children | D01 – D14 |
| [The Trash](./Trash.md) | `SoftDeletes`: hiding, restoring, purging | R01 – R20 |
| [Reading](./Reading.md) | up, down, sideways, by condition, by page | Q01 – Q25 |
| [Collections and Tables](./Collections.md) | a result as a tree, breadcrumbs, the console | T01 – T10 |
| [Checking and Repairing](./Repairing.md) | damage found and mended, imports, migrations, quiet writes | H01 – H13, S01, L01 – L03 |
| [Listeners and Transactions](./Listeners.md) | what a listener may do, what a refusal leaves behind | E01 – E19 |
| [Models of Your Own](./OwnModels.md) | strategies, keys, scopes, locks, large trees | K01 – K30 |

The letters and numbers are those of the [Use Case Matrix](../UseCaseMatrix.md), which tells what works on which kind
of model and names the tests that prove it.

## What are you looking for?

| You want to | See |
|---|---|
| create the first node | [C01](./Creating.md#c01-the-first-root) |
| save what a form sends, `parent_id` included | [C07](./Creating.md#c07-by-the-parent-column-alone), [M05](./Moving.md#m05-by-the-parent-column) |
| change the order of siblings | [M03](./Moving.md#m03-swap-with-a-sibling), [M08](./Moving.md#m08-to-another-place-under-the-same-parent) |
| show breadcrumbs | [Q01](./Reading.md#q01-the-way-up-to-the-root), [T04](./Collections.md#t04-a-few-deep-nodes-become-breadcrumbs) |
| render a menu or send a tree as JSON | [T01](./Collections.md#t01-a-flat-result-becomes-a-tree) |
| find what belongs to a section and everything below it | [Q10](./Reading.md#q10-a-branch-as-a-condition-in-a-query) |
| delete a section with all it holds | [D01](./Deleting.md#d01-a-node-and-everything-below-it) |
| delete a section and keep what it holds | [D10](./Deleting.md#d10-a-node-its-children-going-to-its-parent) |
| protect a node | [E02](./Listeners.md#e02-a-move-called-off), [E03](./Listeners.md#e03-a-delete-called-off), [K04](./OwnModels.md#k04-a-node-with-children-is-not-deleted) |
| keep a tree for each tenant, site or language | [C22](./Creating.md#c22-a-root-in-a-tree-of-your-choice), [E18](./Listeners.md#e18-a-listener-that-gives-a-new-node-its-tree-or-its-parent) |
| import thousands of nodes | [H03](./Repairing.md#h03-an-import-that-has-the-parent-links-alone) |
| mend a tree that shows the wrong nodes | [H02](./Repairing.md#h02-bounds-written-past-the-model), [H07](./Repairing.md#h07-a-node-deleted-through-a-query) |
| let several people edit one tree | [K11](./OwnModels.md#k11-two-writers-at-once) |

## How to read a page

Each page begins with a tree. Every example starts from it, unless it shows one of its own, and its nodes are
variables that have just been read: `$phones` is the node "Phones".

`Category` has one tree in its table, `Menu` has many, and `Page` uses `SoftDeletes`:

```php
class Category extends Model
{
    use UseTree;

    protected $fillable = ['title', 'parent_id'];
}

class Menu extends Model
{
    use UseTree;

    protected $fillable = ['title', 'parent_id'];

    protected static function buildTree(): Builder
    {
        return Builder::defaultMulti();
    }
}

class Page extends Model
{
    use SoftDeletes, UseTree;

    protected $fillable = ['title', 'parent_id'];
}
```

`parent_id` has to be among the fillable attributes for `create()` and `update()` to take it. Left out, Eloquent
drops it without a word, and the node stays where it was.

`// => value` is what a call returns. Nodes are named by their titles, so `// => ['Android', 'Apple']` stands for two
models. `// throws …` is the exception, and then the tree is as it was. A tree below the code is the tree after it.

## Related

- [Use Cases](../UseCases.md) — whole scenarios: a catalogue, tenants, comments, drag and drop
- [Quick Start](../QuickStart.md) — from nothing to a working tree
