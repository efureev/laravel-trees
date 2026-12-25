<p align="center">
  <img src="./docs/assets/logo/logo.svg" alt="laravel-trees" width="520">
</p>

# Laravel Tree Structure

![PHP Laravel Package](https://github.com/efureev/laravel-trees/workflows/PHP%20Laravel%20Package/badge.svg?branch=master)
![PHP Version](https://img.shields.io/badge/php-8.5%20%7C%208.6-blue.svg)
![Laravel Version](https://img.shields.io/badge/Laravel-13.*-red.svg)
[![Total Downloads](https://poser.pugx.org/efureev/laravel-trees/downloads)](https://packagist.org/packages/efureev/laravel-trees)
[![License](https://poser.pugx.org/efureev/laravel-trees/license)](https://packagist.org/packages/efureev/laravel-trees)
[![composer.lock available](https://poser.pugx.org/efureev/laravel-trees/composerlock)](https://packagist.org/packages/efureev/laravel-trees)
[![Latest Stable Version](https://poser.pugx.org/efureev/laravel-trees/version)](https://packagist.org/packages/efureev/laravel-trees)
[![Maintainability](https://qlty.sh/gh/efureev/projects/laravel-trees/maintainability.svg)](https://qlty.sh/gh/efureev/projects/laravel-trees)
[![Code Coverage](https://qlty.sh/gh/efureev/projects/laravel-trees/coverage.svg)](https://qlty.sh/gh/efureev/projects/laravel-trees)
![PHPStan Level](https://img.shields.io/badge/PHPStan-Level%205-brightgreen?style=flat)

A Laravel package for implementing multi-tree hierarchical structures using the Nested Set Model.

## Overview

This package supports Multi-Tree structures (multiple root nodes) and allows movement of nodes between trees.
It works with various model primary key types: `int`, `uuid`, and `ulid`.

## Key Advantages

- **Multi-Tree Support**: Manage multiple independent trees within the same table
- **Cross-Tree Operations**: Move nodes between different trees with ease
- **Flexible Primary Keys**: Works with various key types including `int`, `uuid`, and `ulid`
- **Comprehensive Tree Health Tools**: Built-in validation and repair utilities for tree integrity
- **Performance Optimized**: Efficiently retrieves hierarchical data with minimal database queries
- **Modern PHP Support**: Utilizes modern PHP 8.x features and strict typing
- **Flexible Configuration**: Highly customizable attribute naming and behavior
- **Well Documented**: Complete documentation with practical examples
- **Thoroughly Tested**: Comprehensive test suite ensuring reliability

### What are nested sets?

[Nested Set Model](http://en.wikipedia.org/wiki/Nested_set_model) is an efficient way to store hierarchical data in
relational databases:

> The nested set model numbers nodes according to a tree traversal, which visits each node twice, assigning numbers in
> the order of visiting, and at both visits. This leaves two numbers for each node, which are stored as attributes.
> Querying becomes inexpensive: hierarchy membership can be tested by comparing these numbers. Updating requires
> renumbering and is therefore expensive.

### Ideal Use Cases

NSM shows good performance when:

- Trees are updated infrequently
- Fast retrieval of related nodes is needed
- Building multi-depth menus or category structures

## Visualization

<div>
  <img src="./docs/assets/tree.png" alt="html tree" style="max-width: 400px" />
  <img src="./docs/assets/table.png" alt="console tree" style="max-width: 800px" />
</div>

## Requirements

- PHP: >= 8.5 (tested on 8.5 and 8.6)
- Laravel: >= 13.0

It is highly recommended to use a database that supports transactions (like PostgreSQL) to protect tree structures from
corruption.

## Installation

```shell
composer require efureev/laravel-trees
```

## Documentation

- [Concepts](./docs/Concepts.md)
- [Quick Start](./docs/QuickStart.md)
- [Tree Shapes](./docs/Basic.md)
- [Architecture](./docs/Architecture.md)
- [Advanced Tree Configuration](./docs/AdvancedTreeConfig.md)
- [Database Migration](./docs/Migration.md)
- [Creating Nodes](./docs/CreatingNodes.md)
- [Managing Nodes](./docs/ManagingNodes.md)
- [Retrieving Nodes](./docs/ReceivingNodes.md)
- [Collections](./docs/Collections.md)
- [Model Helpers](./docs/Helpers.md)
- [Soft Deletes](./docs/SoftDeletes.md)
- [Console Commands](./docs/Console.md)
- [Health Checks and Fixing](./docs/HealthAndFix.md)
- [Troubleshooting](./docs/Troubleshooting.md)
- [API Reference](./docs/ApiReference.md)
- [Use Cases](./docs/UseCases.md)
- [Use Case Matrix](./docs/UseCaseMatrix.md)
- [Performance](./docs/Performance.md)
- [Limitations](./docs/Limitations.md)

## Testing

The test suite runs against PostgreSQL. If you don't have PostgreSQL installed locally, use the bundled Docker setup
(PostgreSQL 18):

```shell
# Run the whole test suite inside Docker (spins up PostgreSQL 18 automatically)
composer test:docker       # on PHP 8.5, then on PHP 8.6
composer test:docker:8.6   # on one of them
```

The lowest versions of the dependencies the package allows are a build argument away:

```shell
DEPENDENCIES=lowest composer test:docker:8.5
```

Or run the tests directly against an available PostgreSQL instance:

```shell
DB_HOST=localhost DB_PORT=5432 DB_DATABASE=forge DB_USERNAME=forge DB_PASSWORD=forge composer test
# or
./vendor/bin/phpunit --testdox
```

### The full gate

`gate` runs the same three checks CI does, in the same order, and stops at the first failure:
PHPStan, PHPCS, PHPUnit.

```shell
composer gate:docker       # inside Docker, PostgreSQL included, on PHP 8.5 and 8.6
composer gate:docker:8.5   # on one of them
composer gate              # against a PostgreSQL you already have running
```

The individual steps are `composer phpstan`, `composer phpcs` and `composer test`.

`composer test-cover:docker` writes a coverage report to `storage/coverage`. It runs on PHP 8.5 only:
the coverage driver does not support 8.6 yet.

### Mutation testing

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
