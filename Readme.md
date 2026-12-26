<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="./docs/assets/hero-dark.svg">
    <img src="./docs/assets/hero.svg" alt="laravel-trees: nested sets for Eloquent" width="100%">
  </picture>
</p>

# laravel-trees

[![CI](https://github.com/efureev/laravel-trees/actions/workflows/php.yml/badge.svg?branch=master)](https://github.com/efureev/laravel-trees/actions/workflows/php.yml?query=branch%3Amaster)
[![Latest version](https://img.shields.io/packagist/v/efureev/laravel-trees?label=version)](https://packagist.org/packages/efureev/laravel-trees)
[![Downloads](https://img.shields.io/packagist/dt/efureev/laravel-trees)](https://packagist.org/packages/efureev/laravel-trees/stats)
![PHP Version](https://img.shields.io/badge/php-8.5%20%7C%208.6-blue.svg)
![Laravel Version](https://img.shields.io/badge/Laravel-13.*-red.svg)

Trees in the tables you already have: categories, menus, comments, departments. A subtree of any depth, or the way up
to the root, is **one query**. The package is a trait for Eloquent models, built on the
[nested set model](https://en.wikipedia.org/wiki/Nested_set_model).

```shell
composer require efureev/laravel-trees
```

There is nothing to register or to publish. [Quick Start](./docs/QuickStart.md) goes on from here.

## Example

```php
use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use UseTree;

    protected $fillable = ['title', 'parent_id'];
}
```

```php
$catalogue = Category::make(['title' => 'Catalogue']);
$catalogue->makeRoot()->save();

$phones = $catalogue->children()->create(['title' => 'Phones']);
$phones->children()->create(['title' => 'Android']);

Category::make(['title' => 'Devices'])->insertBefore($phones)->save();
Category::create(['title' => 'Audio', 'parent_id' => $catalogue->id]);
```

```text
Catalogue
├── Devices
├── Phones
│   └── Android
└── Audio
```

A branch moves with all it holds, by the parent column like any other field, or to an exact place:

```php
$devices = Category::query()->where('title', 'Devices')->first();

$phones->update(['parent_id' => $devices->id]);
```

```text
Catalogue
├── Devices
│   └── Phones
│       └── Android
└── Audio
```

One query, however deep the tree is:

```php
$catalogue->refresh()->descendants;   // => ['Devices', 'Phones', 'Android', 'Audio']
$phones->ancestors;                   // => ['Catalogue', 'Devices']

$tree = Category::query()->defaultOrder()->get()->toTree();   // the whole tree, linked in memory
```

## How it works

Every node holds two numbers, `lft` and `rgt`, and whatever is below it lies between them. This is the first tree of
the example:

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="./docs/assets/nested-set-dark.svg">
    <img src="./docs/assets/nested-set.svg" alt="Walk through the tree once and count: a node gets lft on the way in and rgt on the way out. Catalogue is 1 to 10, and inside it are Devices, 2 to 3, Phones, 4 to 7, with Android, 5 to 6, inside, and Audio, 8 to 9. Phones and everything below it are one range, lft between 4 and 7. A new node moves every number after it by 2" width="100%">
  </picture>
</p>

A branch is a range, and the way up is whatever encloses it. Neither needs recursion, and neither asks how deep the
tree is:

```sql
select * from categories where lft between 4 and 7;     -- Phones, and everything below it
select * from categories where lft < 4 and rgt > 7;     -- everything above Phones
```

The price is paid on a write: a new node moves every number after it. The package does that for you, and
closes the gap when a node is moved away or deleted. [Concepts](./docs/Concepts.md) has the rest.

## Features

- **One tree in a table, or many**, a tree for each tenant, site or post, with nodes moving between them
- **Any key**: `int`, `uuid`, `ulid`, or one of your own making, and columns of any name
- **Every way Eloquent has to write**: `parent_id` from a form, relations, `updateOrCreate()`, observers, soft deletes
- **Refuses rather than breaks**: a move into its own branch, a second root or a missing parent raise an exception,
  and not a row is written
- **Check and repair**: finds a tree that was damaged past the package, and rebuilds it from the parent links
- **Documentation that is tested**: [every use case](./docs/use-cases/README.md) has its tests, and the examples are run
  against what the page says, on PHP 8.5 and 8.6

## Is it for you?

| Yes | No |
|---|---|
| the tree is read far more often than it is written | nodes are added and moved all the time, in one large tree |
| you need whole branches, breadcrumbs, counts of what is below | you only ever need the direct children |
| PostgreSQL | another database: it may work, but is [not tested](./docs/Limitations.md#postgresql-is-the-tested-database) |

A write renumbers the nodes that come after it. [Performance](./docs/Performance.md) has the numbers, and
[Limitations](./docs/Limitations.md) what the package leaves to you. Read both before you decide.

## Requirements

- PHP: >= 8.5 (tested on 8.5 and 8.6)
- Laravel: >= 13.0

A database with transactions, such as PostgreSQL. Several people editing one tree need a lock as well, see
[Transactions](./docs/Transactions.md).

Coming from an older version? [MigrationGuide.md](./MigrationGuide.md) tells what an upgrade needs.

## Documentation

**Getting started**

- [Quick Start](./docs/QuickStart.md) — from nothing to a working tree
- [Concepts](./docs/Concepts.md) — what a nested set is, and the words used here
- [Tree Shapes](./docs/Basic.md) — one tree in the table, or many
- [Database Migration](./docs/Migration.md) — the columns, the indexes, a table that has rows already
- [Advanced Tree Configuration](./docs/AdvancedTreeConfig.md) — column names, key types, tree ids

**Working with trees**

- [Creating Nodes](./docs/CreatingNodes.md)
- [Managing Nodes](./docs/ManagingNodes.md) — moving, promoting, deleting
- [Retrieving Nodes](./docs/ReceivingNodes.md)
- [Collections](./docs/Collections.md) — a result as a tree, breadcrumbs
- [Soft Deletes](./docs/SoftDeletes.md)
- [Events](./docs/Events.md) — which are fired, and what a listener may do
- [Transactions](./docs/Transactions.md) — rollbacks, retries, two writers at once
- [Console Output](./docs/Console.md) — a tree as a table

**Use cases**

- [Every use case, one by one](./docs/use-cases/README.md) — the code, the tree before and the tree after
- [Scenarios](./docs/UseCases.md) — a catalogue, tenants, comments, drag and drop, imports
- [Use Case Matrix](./docs/UseCaseMatrix.md) — what works on which kind of model, and the test that proves it

**Running it**

- [Performance](./docs/Performance.md) — what every operation costs
- [Limitations](./docs/Limitations.md) — what the package leaves to you
- [Health Checks and Fixing](./docs/HealthAndFix.md)
- [Testing and Seeding](./docs/Testing.md) — trees in the tests of your application
- [Troubleshooting](./docs/Troubleshooting.md) — from a symptom to its cause

**Reference**

- [API Reference](./docs/ApiReference.md) — every method on one page
- [Model Helpers](./docs/Helpers.md)
- [Architecture](./docs/Architecture.md) — how it works inside

**The project**

- [Changelog](./CHANGELOG.md)
- [Migration Guide](./MigrationGuide.md) — what an upgrade needs
- [Contributing](./CONTRIBUTING.md) — the tests, the gate, what a change needs
- [Security Policy](./.github/SECURITY.md) — how to report a vulnerability

## License

[MIT](./LICENSE)
