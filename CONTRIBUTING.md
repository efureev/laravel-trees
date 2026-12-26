# Contributing

Bug reports and pull requests are welcome at [github.com/efureev/laravel-trees](https://github.com/efureev/laravel-trees).

A report about a broken tree is best told as a [use case](./docs/use-cases/README.md): the tree before, the call, the
tree after, and the output of `(new HealthyChecker(Category::class))->check()`.

## Setting up

Docker is all you need. The images bring PHP 8.5 or 8.6 and PostgreSQL 18, and nothing of them is left running.

```shell
composer install
composer gate:docker
```

## The gate

`gate` runs the same three checks CI does, in the same order, and stops at the first failure: PHPStan, PHPCS,
PHPUnit.

```shell
composer gate:docker       # inside Docker, PostgreSQL included, on PHP 8.5 and 8.6
composer gate:docker:8.5   # on one of them
composer gate              # against a PostgreSQL you already have running
```

The individual steps are `composer phpstan`, `composer phpcs` and `composer test`.

## Tests

> [!WARNING]
> The suite wipes the database it runs on. Never point it at one that holds anything.

```shell
composer test:docker       # on PHP 8.5, then on PHP 8.6
composer test:docker:8.6   # on one of them
```

The lowest versions of the dependencies the package allows are a build argument away:

```shell
DEPENDENCIES=lowest composer test:docker:8.5
```

Or directly against a PostgreSQL instance:

```shell
DB_HOST=localhost DB_PORT=5432 DB_DATABASE=forge DB_USERNAME=forge DB_PASSWORD=forge composer test
```

`composer test-cover:docker` writes a coverage report to `storage/coverage`. It runs on PHP 8.5 only: the coverage
driver does not support 8.6 yet.

## Mutation testing

Coverage tells which lines the tests run, not whether they would notice a mistake there.
[Infection](https://infection.github.io) makes the mistakes: it turns `<` into `<=`, drops a call, swaps
the branches of a condition, one at a time all over `src/`, and runs the tests against each. A change that
no test notices is reported as escaped.

```shell
composer mutation:docker                                 # all of src/: the better part of an hour
MUTATION_ARGS="src/Table.php" composer mutation:docker   # one file
MUTATION_ARGS="--threads=4" composer mutation:docker     # with fewer processes at once
```

The reports go to `storage/mutation`; `infection.html` shows every change in its place. Like coverage, it runs
on PHP 8.5 only. An escaped mutant is a question rather than an error: some of them do the same as the
original. What is left out, and why, is written in `infection.json5`.

## What a change needs

| You have | Then also |
|---|---|
| fixed a defect | a test that fails without the fix, and a row under "What 7.1 fixed" or its successor in [the matrix](./docs/UseCaseMatrix.md) |
| added a public method or a behaviour | a row in the matrix, a case in `tests/Functional/UseCases/Cases`, and its description in [`docs/use-cases`](./docs/use-cases/README.md) |
| changed what a user sees | an entry in [CHANGELOG.md](./CHANGELOG.md), and a section in [MigrationGuide.md](./MigrationGuide.md) if an upgrade needs work |
| added a page to `docs/` | a line in the list of [Readme.md](./Readme.md#documentation) |

Everything in `src/` that is not `private` is public API under [SemVer](https://semver.org). Renaming a method or
narrowing a signature waits for the next major version.

## Examples in the documentation

They are run, so that they stay true. `DocumentedUseCasesTest` takes every `##` section with something to compare:

- a tree ahead of the code is planted, a tree after it is compared;
- `$call();   // => value` and `$call();   // throws Exception` are checked line by line;
- a `console` block is compared with what was drawn to `$output`;
- `<!-- model: Menu -->` picks the model, and `<!-- broken -->` allows a tree that is not sound at the end;
- a call that throws has to leave every row as it was. `<!-- stamped -->` says that it leaves a new `updated_at`.

A test checks as well that every example parses, that every link leads somewhere, and that every row of the matrix is
described.
