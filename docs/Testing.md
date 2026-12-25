# Testing and Seeding

How to plant trees in the tests and the seeders of an application. Two things are different from other models: a
node needs a place, and the package needs the events of the model.

## In a test

Plant the tree the way the application does, and compare titles rather than bounds. The numbers are the business of
the package, and any other node of the test shifts them.

```php
$catalogue = Category::make(['title' => 'Catalogue']);
$catalogue->makeRoot()->save();

$phones = $catalogue->children()->create(['title' => 'Phones']);
$phones->children()->create(['title' => 'Android']);

$catalogue->refresh()->descendants()->pluck('title')->all();   // => ['Phones', 'Android']
```

`refresh()`, because the bounds of `$catalogue` have grown since it was created: `descendants()` looks between the
bounds the object holds. The writing methods read them on their own.

One assertion covers what a test did not think of:

```php
(new HealthyChecker(Category::class))->isBroken();   // => false
```

`RefreshDatabase` works as usual. Run the tests on the database the application runs on: the package is
[tested on PostgreSQL](./Limitations.md#postgresql-is-the-tested-database).

`Event::fake()` without arguments switches the package off, for it takes the events of the models as well. Name the
events to fake: `Event::fake([OrderShipped::class])`.

## With a factory

On a model with one tree `Category::factory()->create()` is refused: a node has to have a place. Give it a parent,
and nothing else is needed:

```php
Category::factory()->create(['parent_id' => $catalogue->id]);
Category::factory()->count(5)->create(['parent_id' => $catalogue->id]);
```

For the root there is a state. `_setRoot` is not a column, see
[K05](./use-cases/OwnModels.md#k05-a-plain-save-that-creates-the-root):

```php
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return ['title' => fake()->unique()->word()];
    }

    public function root(): static
    {
        return $this->afterMaking(static fn(Category $category) => $category->makeRoot());
    }
}
```

`Category::factory()->root()->create()` makes the root. With many trees in the table a plain `create()` does: every
node with no parent starts a tree.

## In a seeder

> [!WARNING]
> `WithoutModelEvents` on a seeder, the `DatabaseSeeder` above all, switches the package off for it and for every
> seeder it calls. The database then refuses the first node, because its bounds are missing. Remove the trait, or
> seed the trees outside of it.

A few hundred nodes are planted like in a test. For more, insert the rows with their parents and let the repair
number them:

```php
$rows = [];

foreach (range(1, 1000) as $id) {
    $rows[] = [
        'id'        => $id,
        'title'     => "Category $id",
        'parent_id' => $id === 1 ? null : intdiv($id, 2),
        'lft'       => 0,
        'rgt'       => 0,
        'lvl'       => 0,
    ];
}

DB::transaction(static function () use ($rows) {
    DB::table('categories')->insert($rows);

    Category::fixTree();
});

Category::root()->first()->descendants()->count();   // => 999
```

After explicit keys PostgreSQL has to be told where to go on:

```php
DB::statement("select setval('categories_id_seq', (select max(id) from categories))");

Category::create(['title' => 'One more', 'parent_id' => 1])->id;   // => 1001
```

## Related

- [Health Checks and Fixing](./HealthAndFix.md) — what the check looks at
- [Events](./Events.md#without-events) — what else switches the package off
- [Repairing](./use-cases/Repairing.md#h03-an-import-that-has-the-parent-links-alone) — the same for an import
