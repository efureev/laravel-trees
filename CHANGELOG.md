# Changelog

## [unreleased]

### Added

- `Readme.md` shows how a nested set works in an animated picture, `docs/assets/nested-set.svg`
- A security policy, forms for a bug and for an idea, and a checklist for pull requests
- Links to the documentation, the issues and the security policy for Packagist, in `composer.json`

### Changed

- `Readme.md` starts with the installation, and keeps five badges out of ten
- 6.x gets no more fixes, security ones included, and `MigrationGuide.md` says so
- The description and the keywords of the package on Packagist say what it is: nested sets for Eloquent

### Fixed

- The CI badge said "no status" while the build was green

## [7.1.0](https://github.com/efureev/laravel-trees/compare/v7.0.0...v7.1.0) (2026-12-26)

A minor, though a long one: a review of the whole package for ways to end up with a broken tree, or
with a wrong answer about a sound one. It found 80, and each has a test that fails on 7.0.0. PHP 8.6
is supported next to 8.5.

**No signature changed, and the schema is the same.** Three things behave differently, and
[MigrationGuide.md](./MigrationGuide.md) has the details: a changed `parent_id` moves the node, a
`deleting` listener sees the children, and calls that used to break the tree without a word raise an
exception.

### Added

- An animated picture at the top of `Readme.md`, `docs/assets/hero.svg` and `hero-dark.svg` for the dark
  theme: a walk through a forest, into a tree and to the tree inside it. It is plain SVG with CSS, and
  stands still for those who have asked their system for less motion
- A logo for the package under `docs/assets/logo/`, a tree in a tree: `logo.svg` (horizontal
  lock-up) and `logo-dark.svg` for dark backgrounds, `logo-icon.svg` (the mark),
  `logo-icon-small.svg` (simplified, for 16 and 32 px), `logo-icon-solid.svg` (on red, for app
  icons), `logo-og.svg` (1200×630 social card) and `logo-social.svg` (1280×640, the 2:1 GitHub
  renders repository previews at), plus rasterised `png/` sizes — favicons 16/32/48, app icons
  64…1024, `apple-touch-icon.png`, the lock-up at 1x and 2x, `og-image.png`, `social-preview.png` —
  and `docs/favicon.ico`, bundling 16/32/48 for hosts that look for it at the docs root
- `DocumentedPerformanceCountsTest`, one per tree shape: every number in the cost table of
  `docs/Performance.md` is now asserted from the query log, the way `DocumentedQueryCountsTest`
  already backs the "Queries" column of `docs/ApiReference.md`
- PHP 8.6 in the CI matrix and in the Docker setup, next to 8.5. `composer test:docker` and
  `composer gate:docker` run both, `:8.5` and `:8.6` after the name run one, and
  `DEPENDENCIES=lowest` resolves the lowest versions the constraints allow, as CI does
- A changed `parent_id` moves the node: `$node->update(['parent_id' => $id])` does what
  `appendTo()` does, and `null` promotes the node on a multi-tree model. The column used to be
  written as it was, with the bounds left inside the old parent
- `setTree($id)->save()` on a root moves its whole tree to the new id
- `fixTree()`, `fixSubTree()`, `fixMultiTree()` and `makeGap()` are part of `QueryBuilderV2`, so
  `Category::fixTree()` works as the documentation has always shown it. The trait
  `QueryBuilder\Fixing` was in the package and nothing used it
- [docs/UseCaseMatrix.md](./docs/UseCaseMatrix.md): every use case against every kind of model, and
  every defect fixed in this release, each with the test that proves it. The cases run on twelve
  model shapes, and a test compares the page with them
- Mutation testing of `src/` with Infection: `composer mutation:docker`. It changes the sources in small
  ways, one at a time, and tells which changes no test has noticed. [CONTRIBUTING.md](./CONTRIBUTING.md#mutation-testing)
  has the details
- [docs/use-cases](./docs/use-cases/README.md): every use case of the matrix described, with the code, the tree
  before and the tree after. The examples are run by the test suite and compared with what the page says
- [docs/Events.md](./docs/Events.md), [docs/Transactions.md](./docs/Transactions.md) and
  [docs/Testing.md](./docs/Testing.md): which events are fired and what a listener may do, two writers at once,
  trees in the tests and seeders of an application
- [docs/UseCases.md](./docs/UseCases.md): comments, drag and drop, select lists, goods of a section, inherited
  settings, copying a branch, synchronization with another system, a nightly check
- [CONTRIBUTING.md](./CONTRIBUTING.md), with what the readme had about the tests
- `docs/Limitations.md` tells what `saveQuietly()`, `deleteQuietly()` and `withoutEvents()` do to a
  tree

### Changed

- A `deleting` listener finds the children of the node where they are, wherever it is registered. They
  used to be lifted to the parent before the listeners in `booted()` and the observers were called
- `WrongParentCheck` counts a node whose level is not the number of nodes its bounds put it inside of
- `fixTree()`, `fixSubTree()` and `fixMultiTree()` refuse a tree when a global scope hides a child of a
  node the model can see, and `makeGap()` refuses a multi-tree model when nothing says which tree
- A write reads the node back together with its target before it touches anything, so an object
  loaded before somebody else's insert moves from where its row is now. `makeRoot()->save()` on an
  existing node takes five statements instead of three or four, inserting a root into a tree you
  name takes two instead of one, `removeDescendants()` three instead of two. A move still takes five
- What used to be accepted and left a broken tree behind is refused, before anything is written:
  a second root in an occupied tree of a multi-tree model, a node placed beside a root or beside
  one of its own descendants, a new `tree_id` on a node that is not a root, a `parent_id` that
  names no node. [MigrationGuide.md](./MigrationGuide.md) lists the exceptions
- `makeRoot()->save()` on a node that is a root already leaves it in its tree, whatever else is
  dirty. It used to be handed a new tree id when any other attribute had changed
- Repair moves only the node whose parent link is broken. What hangs below it stays there, where
  the whole branch used to be flattened under the root
- The Docker image takes its dependencies from `composer.json` alone and no longer mounts the
  sources, which brought the `vendor/` of the host along. PostgreSQL is published on a free port
  of `127.0.0.1` instead of 5432; `DB_HOST_PORT` picks one
- `illuminate/support` and `symfony/uid` are required by name. The package has always used both, and
  they came along with `illuminate/database`. `illuminate/console`, for `Table`, is suggested
- Development dependencies: `infection/infection` ^0.35, `orchestra/testbench` ^11.5, `phpunit/phpunit` ^13.4,
  `phpstan/phpstan` ^2.4, `symfony/var-dumper` ^8.2, `ergebnis/composer-normalize` ^2.59
- The archive Composer downloads leaves out the Docker and tooling files as well as `docs/` and
  `tests/`
- The sources use what PHP 8.5 offers: `array_first()` and `array_last()`, the pipe operator,
  first-class callables, `new` without parentheses, and `#[\Override]` on everything that
  overrides Eloquent

### Fixed

- `deleteWithChildren()` deleted the nodes that follow the branch as well, when a `deleting` listener
  had deleted the children first
- A `creating` listener or an observer that called an insert off, or threw, left a hole in the
  numbering, and so did `saveOrIgnore()` when the database ignored the row
- A `deleting` listener or an observer that called a delete off left the children lifted out of the
  node
- A `creating`, `updating` or `deleting` listener that wrote to the tree left it with colliding bounds or
  a hole
- A `creating` or `updating` listener that started a tree while another node was becoming a root had it
  share one tree id with that node. The node takes the next free id now, and a tree that was asked for
  by its id is refused with `UniqueRootException`
- A model that raises a version of its row with `increment()` in its own `performUpdate()` got broken
  bounds with the second move of the same object
- A listener called ahead of the package's, from `booting()` or from a trait named before `UseTree`, found
  the tree half done after an update and a delete. The tree is in order before the first `updated` or
  `deleted` listener is called now
- A `saving` listener called ahead of the package's that answered with a value left a node with a new
  `parent_id` where it was
- An `updating` listener called ahead of the package's that gave a parent to a node becoming a root left it
  a root with a parent
- A `creating`, `updating` or `deleting` listener called ahead of the package's that answered with a value,
  as `fn($node) => $node->slug = ...` does, kept the package from its work: the children of a deleted node
  were left with no parent
- A model that adds a condition to its update or delete, such as an optimistic lock, and finds no row had
  its bounds changed all the same, and nodes ended up on top of each other. It does not matter where the
  condition is added: in `performUpdate()` or in `setKeysForSaveQuery()`
- A node that a constraint of the database refused left a hole in the numbering. `createOrFirst()` and
  `firstOrCreate()` take that refusal for an answer, so there was no error to see
- A delete that the database refused, for a foreign key that points at the node, left the children lifted to
  its parent
- Changes made to a target and not saved yet were lost when a node was put next to it: the target is read
  back, and `$parent->save()` found nothing to write
- A collection that had been linked took no notice of nodes added to it or taken out later, so `toTree()` left
  them out of the tree. `linkNodes()` after `toTree()` set no `parent`, though it is what it is asked for
- `HealthyChecker` and the repair failed with an SQL error on a model with a global scope that orders or with
  `$withCount`, and on a connection with a table prefix
- `has('descendants.descendants')`, `has('children.descendants')` and other existence queries inside one another
  failed with an SQL error
- `parentsByModelId()` took no further condition: with `where()`, `byLevel()` or `notRoot()` after it the column
  was ambiguous
- `lazyById()`, `chunkById()` and the like over `children()`, `descendants()` or any query in tree order skipped
  nodes and repeated others
- `Model::automaticallyEagerLoadRelationships()` had no effect on nodes
- With a read replica that lags, two trees created in a row could get one id, and a node was refused a parent that
  had just been created
- `Table::fromModel()` printed no rows for a node that is not a root
- A `delete()` that failed after its row was gone, for a deadlock, was skipped by the second attempt of
  `DB::transaction($callback, 3)`
- `Migrate` failed on a table in a schema of its own, `shop.nodes`
- The parent column was a UUID next to an integer key when the model used `HasUuids` for another column
- A UUID or another string key was cast to an integer in the parent column when Laravel learned of its type after
  the package: with `HasUuids` in the same class, or with the `Table` attribute
- An unsaved target raises the documented `UnsavedNodeException`, which extends the exception raised before
- The documentation of UUID keys, of adding a tree to a table with rows and of the last step of the quick start
  did not work as written
- A parent or a tree that a `creating` or `updating` listener set was written, and the node went where it
  would have gone without it
- `increment()` after a move that a listener or the database had refused changed the bounds and not
  `parent_id`
- `forceSave()` through an object out of date wrote its old parent back
- `fixSubTree()` through an object out of date broke a sound tree, and `fixTree($root)` with a root read
  without its tree column numbered every tree as one
- `HealthyChecker` called a tree sound whose nodes lay astride one another, or inside a node that is not
  their parent, or whose levels were all off by the same number
- Repair laid the tree on top of a leaf that a global scope hid
- `removeDescendants()` gave nodes that were in the trash already a new `deleted_at`, so
  `restoreWithDescendants($since)` brought them back with the rest
- After a `forceDelete()` that was refused with an exception the next plain `delete()` of the object
  removed the row for good
- Moving or deleting through an object whose bounds were out of date scattered the tree, and
  `removeDescendants()` deleted whichever nodes had the old numbers by then.
  `restoreWithDescendants()` missed its own subtree for the same reason
- `deleteWithChildren()` stopped by a `deleting` listener left the operation armed, so the next
  plain `delete()` of that object stranded the children. A soft one followed by `forceDelete()` did
  the same, and a `restore()` right after it did nothing
- Purging a node whose children are all trashed left them pointing at a parent that is gone. They
  are lifted to its parent, and a living root, which has none, refuses
- A move back under the parent the object remembered, after another object had moved the node, went
  through for the bounds and not for `parent_id`. On a model with timestamps `up()` was enough
- `up()` and `down()` did nothing on an object that had just moved to another tree. A node knows its
  bounds, level and tree after a move of its own now
- `increment()` with a move pending changed the bounds and not `parent_id`
- A new root that the database refused kept the tree id picked for it, and took the tree over when
  it was saved again
- A `ChildrenHandler` that moves or deletes the children through their own models, or answers with
  `deleteWithChildren()`, left the tree with colliding bounds
- `fixTree()` without a root numbered all the trees of a multi-tree model as one
- Repair took a parent in another tree for one that is gone, and replaced the link. It corrects
  `tree_id` instead. This is what mends a tree whose root alone was given a new id by `setTree()`
- `fixSubTree()` pulled in a sibling whose bounds the branch overlapped
- `whereAncestorOf()` returned nodes of other trees
- A generated integer tree id could repeat the id of a trashed tree, or of one that a global scope of the
  model hides
- `up()` and `down()` stopped at a trashed sibling instead of stepping over it
- `trashed()` still answered true after `restoreWithParents()` and `restoreWithDescendants()`
- `fixMultiTree()` skipped nodes whose bounds lay outside their root, which are the ones a repair
  is for, and `fixSubTree()` did not shift trashed nodes along with the rest
- `WrongParentCheck` and `MissingParentCheck` reported healthy nodes on a model with a global scope
- `RootCheck` called an empty single-tree table broken, and did not see a tree that has rows but
  no root on a multi-tree model
- `HealthyChecker` answers with the package's own exception, not a `TypeError`, when the class it
  is given does not exist or is not a node
- An integer type set for the parent column was replaced with `UnsignedInteger`. A
  `bigIncrements` key needs `UnsignedBigInteger` there, and keeps it now
- `toBreadcrumbs()` after `linkNodes()` left the ancestors it fetched unlinked
- `Table::draw()` without a collection failed with a fatal error, and without an argument it wrote past
  the output given to `setOutput()`
- Coverage was never published: the CI step waited for PHP 8.4, which had left the matrix
- `docs/Performance.md` gave one number per operation where the cost depends on the case: a
  move costs five only when it moves — `up()` and `down()` cost six, a move to an adjacent spot
  four, and a re-position under the current parent writes nothing at all, because positioning
  changes no attribute and `save()` finds the model clean. A note lists the three ways
- `docs/Performance.md` said `toLevel($level)` cuts the range it reads; it adds a level
  predicate to a query and leaves the range alone
- `docs/ManagingNodes.md` did not say that a place under the parent a node already has takes
  `forceSave()`: `insertBefore($sibling)->save()` writes nothing there
- `docs/Limitations.md` said `treeValue()` casts what `setTree()` was given, and did not say what a global
  scope does to a write, or that renumbering changes `updated_at`
- `docs/ApiReference.md` said `HealthyChecker` runs three checks of the six, and the repair was
  described as unverified in one place and as covered in another

## [7.0.0](https://github.com/efureev/laravel-trees/compare/v6.1.0...v7.0.0) (2026-09-09)

A major, and a large one: an audit of the package produced this release almost in full. Most
entries are defects that were quietly wrong rather than loudly broken — a delete that re-parented
someone else's children, a bound shift that ran on the wrong connection, health checks that could
not be run on a real tree. It also raises the floor to PHP 8.5; Laravel stays at 13.

**What breaks is short**, and [MigrationGuide.md](./MigrationGuide.md) walks through it: three
signatures only reachable from inside the package, the counts `HealthyChecker` returns, the
order `Table::fromQuery()` expects its configuration in, and one import if you catch
`InvalidConfigException`. Everything else changes behaviour that
was wrong to begin with.

Test coverage over the same period went from 198 tests to 547, and from partial to complete —
every method and every line in `src/` is executed.

### Added

- `docs/Concepts.md`: what a nested set is, the vocabulary the rest of the documentation uses
  without re-explaining, when the shape fits and when a parent link would serve better, and what
  the package adds on top of the scheme
- `RangeCheck` and `RootCheck`, and `MissingParentCheck` joins the list `HealthyChecker` runs.
  Between them they close three blind spots: a tree whose numbering has holes because bounds
  were vacated and never reclaimed — which is what a subtree deleted by query leaves, and what
  every other check reads as perfectly nested; a second root, whose bounds need not collide with
  anything; and an orphan, which was already implemented but commented out of the list, so the
  documentation had to warn that an orphaned node reads as a healthy tree
- Composer script `gate` running PHPStan, PHPCS and PHPUnit in the order CI uses them, plus
  `gate:docker` and a matching `gate` service in `docker-compose.yml`, so the whole CI gate can be
  reproduced locally with one command
- Regression coverage for `QueryBuilder\Fixing::makeGap()` called with a zero offset
- `isDescendantOf()` and `isDirectChildOf()` on the tree trait. `isChildOf()` compares bounds,
  so it answers "is a descendant at any depth" rather than "is a child"; the first of the two is
  the same check under a name that says so, and the second is the one-level question the old name
  is mistaken for, answered from the parent column. `isChildOf()` is unchanged and stays
- `parentsByModelId()` works on single trees as well. It joins a subquery holding the target
  node and compares bounds, and the only thing a single tree lacked was something to join on —
  so the subquery is cross joined instead, which is the same thing without a condition. The
  method no longer raises `NotSupportedException`

### Changed

- Development dependencies sit on their current majors. `squizlabs/php_codesniffer` drops the
  `^3.11 ||` half of its constraint now that 4 is out, and `symfony/var-dumper` moves to `^8.0`
  — the old `^7.0` was the one thing holding a Symfony 7 package in a tree where everything else
  had moved to 8. The rest were already current. Checked in both resolutions CI uses: the
  highest, and `--prefer-lowest`, where the floors are testbench 11.0.0, PHPUnit 13.0.0, PHPStan
  2.2.0, CodeSniffer 4.0.2 and var-dumper 8.0.0
- `Migrate::columnsFromModel()` raises `Fureev\Trees\Exceptions\InvalidConfigException` rather
  than the one from `Php\Support`. Same short name, same message, so a `catch` block only needs
  its import changed — and it now sits under the package's own exception, so
  `catch (Fureev\Trees\Exceptions\Exception)` catches it too
- `Attribute::make()` declares its arguments: `make(AttributeType $name, FieldType $type =
  FieldType::UnsignedInteger)`. The trait it came from took `mixed ...$arguments`, so nothing
  described what an attribute is made of, to a reader or to static analysis. Existing calls are
  unaffected
- **PHP 8.5 is the minimum.** The constraint reads `^8.5`, where v6 asked for `>=8.4` — a floor
  one version lower, and no upper bound at all, so Composer would have installed the package on
  PHP 9 and anything after it. CI, the Docker image and the badges all say 8.5 now
- `Contracts\TreeModel` describes every method the tree traits add, rather than about a third of
  them. Code typed as `Model&TreeModel` — the delete strategies, the relations, the health
  checks — could not call the rest without static analysis objecting. What it leaves out on
  purpose are the methods the traits override rather than add (`getDirty()`, `newCollection()`,
  `newEloquentBuilder()`, `uniqueIds()`) along with the initialiser and booter Laravel calls on
  a trait: those belong to Eloquent, and an intersection with `Model` already covers them.

  Nothing implements the interface and nothing tests for it — `Helper::isTreeNode()` asks
  whether the model uses `UseTree` — so this changes no runtime behaviour and breaks no model.
  A test now fails if the contract and the traits drift apart again
- `Table::fromQuery()` is static, like `fromModel()` and `fromTree()` beside it. It was the odd
  one out, so the form written by analogy was a fatal error rather than a mistake with a
  message — and PHP refuses before any magic could soften it, since a public non-static method
  in a static context does not count as inaccessible and `__callStatic` never runs. Existing
  calls through an instance keep working; what no longer carries over is configuration applied
  before the call, because the table is built by the factory rather than configured in place
- `HealthyChecker::check()` returns six entries rather than three. Code comparing the whole
  array against a literal needs the new keys; `isBroken()` and `getTotalErrors()` are unaffected
- `DuplicatesCheck::check()` and `WrongParentCheck::check()` answer with a number of nodes, as
  the documentation always said they did. They used to count ordered pairs and (child, parent,
  intermediate) triples, so the same single defect scored higher on a bigger tree. Zero still
  means a healthy tree, and `isBroken()` is unaffected
- The `ancestors` and `descendants` relations come back in tree order on every path. Only one
  of the four was ordered before: `descendants` never was, and `ancestors` was ordered when
  read one node at a time but not when eager loaded — `whereAncestorOf()` applies the ordering
  to the builder `whereNested()` hands it, and that builder is discarded except for its wheres.
  `descendants` gains the ordering it never had, and both are now ordered once, outside the
  nested group, where it survives. `has()`, `whereHas()` and `withCount()` build their own
  subquery and are untouched
- Column names are taken as strings everywhere an `Attribute` object used to be handed over
  directly — `Collection::linkNodes()` grouping, the two subquery bounds in
  `parentsByModelId()`, and `byTree()`. Stringification produced the same name, so nothing
  changes, but the object took a route the string does not: `groupBy()` checks a non-string
  argument for `is_callable()` before treating it as a key, and an untyped `data_get()` is all
  that keeps the object from being a fatal
- CI job `lint` renamed to `Static Analysis & Coding Standards` and now runs `composer phpcs`
  next to `composer phpstan`, so the coding standard is enforced instead of merely declared
- `.phpcs.xml` no longer enforces member variable naming: Eloquent exposes database columns as
  snake_case properties (`$model->parent_id`, `$model->tree_id`), which are schema rather than style
- `.phpcs.xml` no longer requires a docblock on every property, joining the other
  `Squiz.Commenting.*` sniffs already disabled there
- `BaseRelation::relationExistenceCondition()` replaced by `addExistenceConstraint()`, which
  applies `whereColumn()` constraints instead of returning a raw SQL fragment. The method is
  protected and had no callers
- `UseNestedSet::shift()` moves both bounds in a single statement instead of one per column.
  Rows are picked by either bound and each column re-checks its own range in a `CASE`, so a row
  with both bounds in range — the common case — is written once rather than twice. Column names
  now go through the query grammar
- `DeleteWithChildren` asks for the trashed rows explicitly on a hard delete instead of relying
  on `Builder::forceDelete()` running on the raw query and skipping global scopes. Behaviour is
  unchanged, the dependency on a Laravel implementation detail is not
- `QueryBuilder\Fixing::makeGap()` declares `int` parameter types. No working call changes
  behaviour: any non-integer argument already produced invalid SQL rather than a query
- `.phpcs.xml` drops `Squiz.ControlStructures.ElseIfDeclaration`: it demands `else if` while
  `PSR2.ControlStructures.ElseIfDeclaration`, pulled in by the `PSR12` base standard, demands
  `elseif`, and the conflict left `phpcbf` unable to fix the file

### Removed

- The dependency on `efureev/support`. Three small things came from it — a `Maker` trait whose
  whole body is `new static(...$arguments)`, one exception class, and a global `instance()`
  helper — and carrying a package for them meant inheriting its release policy: its v6 requires
  PHP 8.5, which the tree has no use for. The package now requires nothing but
  `illuminate/database`, `illuminate/events` and `ext-pdo`
- The `forceSave` reset in `afterRestore()`, which only mopped up the stuck flag if the model
  happened to be restored afterwards. `forceSave()` now clears it on every exit
- `Table::getColumnNames()`, which forwarded to `getExtraColumnNames()` once its cache was
  taken out, and named itself wrongly besides: it returned the extra columns only, never the
  `level` and `ID` that `buildRowData()` adds. The remaining method pairs with
  `getExtraColumnLabel()`. Both are protected on a `final` class, so nothing outside the package
  could reach either
- Commented-out code that referenced methods which do not exist: a `throw` calling a factory
  `DeletedNodeHasChildrenException` never had, a call to an `onRestoredNode…` method absent from
  the whole package, and an abandoned `makeRoot()` signature taking a tree id the method does
  not accept
- `fakerphp/faker` from `require-dev`: the removed `Structure` factories were its only consumer,
  and it still arrives transitively through `orchestra/testbench`
- Dead test fixtures `StructureHelper`, `StructureFactory` and `SoftDeleteStructureFactory`
  referencing the `Structure` model that was removed earlier, together with their `autoload-dev`
  PSR-4 mapping

### Fixed

- `TreeModelContractTest` compares what a signature declares rather than what each side
  resolves it to. PHP 8.5 reports `self` in an interface as the interface's own name while a
  trait still reports the word, so the check went red on 8.5 over a return type nobody had
  touched
- Deleting a node no longer re-parents other people's children. The node's own children were
  found by level — every row in the tree sitting one below the deleted node's parent — so
  deleting a node two levels down handed the cousins to its parent while their bounds said they
  were somewhere else. They are matched by `parent_id` now
- A children handler that refuses a delete by throwing actually prevents it. The handler ran
  from `afterDelete()`, once the row was already gone, so `RefuseToOrphanChildren` announced a
  delete it had not stopped and left the children pointing at a row that no longer existed. It
  runs before the row is removed
- `moveChildrenToParent()` is correct on a node that stays. It shifted the children one to the
  left, which only adds up while the node is on its way out and something else is about to close
  the two bounds it held; called on a live node it left a child sharing a bound with its former
  parent. The children now move out to the place directly after the node, which becomes a leaf,
  and the tree keeps exactly the width it had
- `removeDescendants()` closes the bounds it frees. It deleted the rows and left the node as
  wide as the subtree it no longer had, so `isLeaf()` read `false` off the bounds with no
  children to show for it, and the vacated numbers were never reclaimed — a node appended
  afterwards opened a gap of its own and left the empty pair inside the parent for good. One
  shift now collapses the node's own right bound and moves everything after it up. On a
  soft-deleting model nothing shifts, because the rows are still there holding their place
- `fixTree()` places a node whose parent row is gone under the root of the tree it is
  repairing, and so does `fixMultiTree()`. Both used to hand such a node to a salvage pass that
  ran after the numbering and re-keyed one group at a time to `null`, then walked again with the
  original parent id — looking for a group it had just removed.

  On a whole single tree that made the node a second root, which the package refuses to write
  and no check could see until `RootCheck` existed. On a subtree, and therefore on every tree
  `fixMultiTree()` touches, the node was skipped instead: it kept its old bounds while
  everything around it was renumbered on top of them, so repairing a tree with one dangling link
  left it with five defects rather than one. Nodes caught in a cycle of parent links, which no
  dangling key reveals, are placed the same way
- The health checks run against the model they were handed. Both `HealthyChecker` and
  `AbstractCheck` reduced it to its class name and built a fresh one, discarding a connection
  chosen with `setConnection()` — so a tree on another connection was checked on the default one
  — and the attribute values that `getScopeAttributes()` narrows queries by, which left a scoped
  model checking against a scope of nulls
- `HealthyChecker` runs on a tree of any size. `DuplicatesCheck` cross joined the table with
  itself and compared four combinations of bounds with inequalities; `WrongParentCheck` joined
  three copies. No index helps such a join, so the cost was quadratic — 2.1 s at five thousand
  rows, 33.5 s at twenty thousand, and hours at a million, while the documentation presented the
  checker as the way to verify a tree. Both are now single passes that group and join on
  equality: 3 ms at five thousand rows, 8 ms at twenty thousand, 47 ms at a hundred thousand
- `WrongParentCheck` sees a broken link in a tree of two. It looked for a third row sitting
  between the child and the parent, so with no third row there was nothing to find. It now reads
  the same fact off the level, which also catches a corrupted `lvl` that the previous form could
  not see
- The bound shift runs on the node's own connection. It reached for its query through
  `Model::query()`, which is static and therefore builds a fresh instance carrying the default
  connection: the select and the insert went to the node's connection while the statement that
  rewrites the bounds of the whole tree went elsewhere. Anything using `Model::on()`,
  `setConnection()`, a tenant connection or a read/write split was writing half of each
  operation to the wrong database. It also made the advice in the readme untrue — wrapping a
  write in a transaction did not keep a second writer out, because the second writer's shift
  was not on the connection holding the locks
- `forceSave()` lowers its flag in a `finally`, so it lives exactly as long as the one save it
  was raised for. It was cleared on the `saved` and `updated` events only, and a listener
  vetoing `saving` makes `save()` return before either fires — the flag then stayed raised on
  the model for good, and every later plain `save()` wrote whether or not anything had changed.
  `up()` and `down()` go through the same helper
- `Table` renders its own columns. `getColumnNames()` memoised into a `static` declared inside
  the method, so the cache lived for the whole process rather than for the object: the second
  table built in one request took the first one's columns while showing its own headers, and
  the output was silently wrong rather than an error
- `isMulti()` reports how the model itself is configured. It used to answer about the node a
  pending `appendTo()` / `prependTo()` / `insertBefore()` / `insertAfter()` targeted, which is
  the same answer for two nodes of one class — the tree builder is static — and the wrong one
  for two classes over one table, where a single-tree model reported itself as multi-tree
  purely because of what it was being appended to. The documented meaning, "is the model
  configured with a tree column", is now what the code does. With that settled, the second half
  of the condition in `insertNode()` goes: it asked the same question twice
- `getPlainNodeData()` builds the positional bounds array from the configured column list
  instead of from the order the driver returned the columns in. It used to be
  `array_values()` over the fetched row, so the agreement between the two halves of
  `getNodeBounds()` — attributes for a model, a row for an id — rested on PostgreSQL happening
  to answer in `SELECT` order. Callers read that array by index, and nothing checked it
- `whereNodeBetween()` refuses a multi-tree call carrying nothing but a pair of bounds. It
  reads the tree value off the end of the array, so a two-element array had the right bound
  filtering as a tree id
- `defaultOrder()` no longer leaves the bindings of a raw ordering behind. It cleared the
  `orders` array by hand and nothing else, so a query built as
  `orderByRaw('... ?', [$v])->defaultOrder()` reached the database carrying a value with no
  placeholder left to fill — PostgreSQL answered `bind message supplies 1 parameters, but
  prepared statement requires 0`, and where the counts happened to match instead, every binding
  after it shifted by one. Reachable without naming the method at all: `parents()`,
  `parentsByModelId()`, `whereAncestorOf()` and the `children()` relation all call it. It now
  delegates to Laravel's `reorder()`, which drops the clause, its bindings and the union
  ordering together
- `moveChildrenToParent()` refuses a node with no parent instead of dying on it, and refuses
  before writing anything. It used to shift the descendants first and only then dereference the
  missing parent, so a root left the call with a raw `Error` and a renumbered tree behind it
- `has()`, `whereHas()`, `doesntHave()` and `withCount()` work over the `ancestors` and
  `descendants` relations: `BaseRelation` never implemented `getRelationExistenceQuery()`, so
  Laravel fell back to a key comparison and every such call died with
  `BadMethodCallException: … getExistenceCompareKey()`
- the existence condition for `ancestors` was a copy of the one for `descendants`, so it
  described descendants; it is now the mirror image, and both are scoped by tree, since roots
  all start at `lft = 1` and bounds overlap between trees
- `Migrate::dropColumns()` drops each index under the name `buildColumns()` created it with:
  the name was assembled in two places that had drifted apart, so rolling back a migration
  always failed with `index "…" does not exist` on the very first index
- Promoting an existing node to a root now clears its `parent_id` and works through a plain
  `save()`. `moveNodeAsRoot()` moved the bounds, the level and the tree column but left the node
  pointing at its former parent in another tree, so `isRoot()` answered false and the `parent`
  relation led out of the tree. On top of that `makeRoot()` changed no attribute, so Eloquent
  saved the node as clean, skipped the update and never reached `afterUpdate()` — the whole
  operation was a silent no-op unless `forceSave()` was used
- `parentsByModelId()` raises the package's own `NotSupportedException` on a single tree instead
  of the global `\Exception`, so an application catching `Fureev\Trees\Exceptions\Exception`
  now catches it along with everything else. Not a breaking change: the new type descends from
  the old one, so any existing `catch (\Exception)` still matches
- Promoting a node into an explicitly chosen tree honours a tree id of `0`. `moveNodeAsRoot()`
  picked the requested id with `?:`, so a falsy one was replaced by a freshly generated id — and
  the generator never produces `0` itself, since it returns `max(tree_id) + 1`
- A pending operation is consumed by exactly one `save()`. The reset lived in `afterInsert()`
  and `afterUpdate()`, which hang off `created` and `updated` and only fire when a write
  happened, so a save that found nothing dirty left the operation armed and the next, unrelated
  save executed it — renaming a root could silently move it into a freshly generated tree
- The same operation on a single tree raises `Can not move a node as the root when Model is not
  set to "MultiTree"` instead of silently doing nothing: the exception was already there, but
  the skipped update meant `beforeUpdate()` never ran to throw it
- Column names in the raw SQL behind moving and deleting nodes go through the query grammar.
  PostgreSQL folds an unquoted identifier to lower case while the schema builder creates it
  quoted, so a model with a column named `leftBound` failed with `column "leftbound" does not
  exist` on every move, on deleting a branch and on `leaves()`. The tree column was raw in the
  `Duplicates` and `WrongParent` health checks too
- `Collection::toTree()` and `toBreadcrumbs()` accept the starting key as a string: with an integer
  primary key a string key never matched the cast parent value, so the call silently returned an
  empty collection instead of the subtree
- `QueryBuilder\Fixing::columnPatch()` always signs the offset: `makeGap($cut, 0)` rendered
  `"lft"0` and failed as a SQL syntax error instead of behaving as the no-op it is
- `QueryBuilder\Fixing::columnPatch()` no longer carries an unreachable branch reached only when
  `$cut` was null, where `extract()` left five variables undefined and produced broken SQL
- Composer script `test:docker` now names the `app` service explicitly: without it `docker compose up`
  started `app` and `coverage` at once, both running the full suite against the same database and
  wiping each other in `setUp()`, so the script failed regardless of the state of the code
- Coding standard violations across `src/` and `tests/`, so `composer phpcs` passes: bracketed
  null-coalesce and unary operations, folded an adjacent string concat, moved a migration file
  docblock ahead of its imports, and wrapped three over-long lines
- Stale comment in `.docker/Dockerfile` claiming the default command is a `PHPCS + PHPUnit` gate,
  while `CMD` runs `composer test`

- `Collection::fillMissingIntermediateNodes()`, and with it `toBreadcrumbs()`, fetches the
  missing ancestors of the whole collection in one query instead of one per node. Every node asks
  the same shape of question — which rows enclose its bounds — so they fold into a single `OR`
  group; for multi-trees the tree condition sits inside each group, since the nodes may come from
  different trees
- Deleting a node refreshes that node alone. `Model::refresh()` also reloads every relation that
  happens to be loaded, one query each, and `Collection::linkNodes()` leaves `children` — plus
  `parent` on request — set on every node it walks, so deleting a node taken from `toTree()` cost
  three queries where one was needed. Nothing was preserved by those reloads either: `refresh()`
  discarded the caller's relations and read them again. Where a relation is genuinely consulted —
  `isLeaf()` on a soft-deleting model — the count is unchanged
- Deleting a node no longer runs a `select count(*)` over its children. The answer went to
  `onDeletingNodeHasChildren()`, whose body is a commented-out throw, so nothing read it; where
  the model does not soft-delete, `isLeaf()` answers the same question from the bounds already in
  memory. `beforeDelete()` also refreshes first now, so both of its checks see current data
  rather than a stale model

### Fixed — documentation

- The "Queries" column of the API reference. Five of its numbers had drifted as the code under
  them changed: deleting a node with children costs seven statements rather than three, moving a
  sibling six rather than five, `saveAsRoot()` two rather than three, and
  `moveChildrenToParent()` four. `DocumentedQueryCountsTest` asserts every number in that column
  now, so a change in cost shows up as a failing test instead of a stale table
- The limitation about tree id types was missing from `Limitations.md` — `setTree()` stores the
  value as given while reading goes through the cast, so a string in an integer column compares
  unequal until the row is read back
- `getTreeConfig()`, `getTreeBuilder()`, `Table::setOutput()` and `Table::setCollection()` were
  in neither the reference nor its internal list; `initializeUseTree()` and `uniqueIds()` join
  the internal list
- The warning that `Fixing` is "not verified and tested on new Version 5" is gone from the docs
  and from the trait itself. It is tested now — a broken tree, a broken subtree, several trees
  at once, an orphan, a cycle of parent links, a tree with no root — and two defects in the
  repair were fixed in the course of writing those tests. It still rewrites every bound it
  touches, so the documentation calls it a last resort rather than untested
- The main example in `docs/AdvancedTreeConfig.md` did not parse: a missing semicolon after
  `setAttributes(...)`, plus `use Fureev\Trees\UseTree;` written inside the class body, which
  resolves against the current namespace and fails with `Trait "App\Models\Fureev\Trees\UseTree"
  not found`. All three examples in that file now carry proper imports
- The "chain of parent nodes in Laravel-Relation manner" section of `docs/ReceivingNodes.md`
  showed `$node->descendants` twice instead of `$node->ancestors`
- `parentByLevel()` was documented as returning a collection and as being equivalent to
  `parents($level)`; it returns a single model, `parents($level)->first()`
- `parentWithTrashed` was documented as a chain of parent nodes; it is a `BelongsTo`, one parent
- `docs/Helpers.md` listed `isSoftDelete()` as a public helper, but it is `protected`, so
  `$node->isSoftDelete()` falls through to Eloquent's `__call` and throws `BadMethodCallException`.
  The two working alternatives are documented instead. `parentValue()` was typed `?int` while it
  returns `int|string|null` for uuid and ulid keys
- Eleven query helpers in `docs/ReceivingNodes.md` had empty descriptions, `nextNodes()` among
  them, which also returns the node's own descendants
- `Migrate::dropColumns()` was not documented anywhere; `docs/Migration.md` now shows the rollback

## [6.1.0](https://github.com/efureev/laravel-trees/compare/v6.0.0...v6.1.0) (2026-06-05)

### Fixed

- `QueryBuilderV2::whereAncestorOf()` now supports an `or` boolean condition, fixing eager-loading of the
  `ancestors`/`descendants` relations (`Model::with('ancestors')` previously returned empty collections)
- `AncestorsRelation::matches()` corrected (an ancestor must contain the node within its bounds), so eager/`match`
  pairing of ancestors works for both single- and multi-trees without leaking across trees
- `Healthy\MissingParentCheck`: fixed infinite recursion (the `EXISTS` subquery now uses a dedicated builder instead of
  reusing the main query)
- `QueryBuilder\Fixing` repair logic is now operational again: `fixTree()`, `fixSubTree()`, `fixMultiTree()`,
  `reorderNodes()` — fixed enum attribute name cast, nullable parent in `reorderNodes()`, and multi-tree descendant
  scoping by `tree_id`

### Added

- Docker `coverage` service (bundled `pcov`) writing reports to `./storage/coverage`, plus composer script
  `test-cover:docker`
- Test coverage for previously untested areas: health checks (`Healthy/*`), tree fixing (`QueryBuilder\Fixing`),
  package exceptions (`Exceptions/*`), and ancestors/descendants relations (eager/lazy loading, multi-tree scoping)
- Multi-tree UUID support coverage: `MultiCategoryWithUuid` test model and `tests/Functional/Tree/Multi/Uuid/*`
  suite (basic/creation/deletion/movement/query-builder), mirroring the existing ULID multi-tree tests
- Multi-tree (base key) movement and deletion coverage: `tests/Functional/Tree/Multi/MoveTest.php` (within-tree,
  between-trees, sub-tree relocation) and `tests/Functional/Tree/Multi/DeleteTest.php` (root, leaf,
  cascade `deleteWithChildren`, move-children-to-parent)
- `UseConfigShorter` trait coverage: `tests/Unit/UseConfigShorterTest.php` (attribute/value shortcuts for uno &
  multi trees, `isRoot`/`isLevel`/`isEqualTo`/`getBounds`/`treeValue`, soft-delete config, and custom column
  names via `CustomColumnsCategory`)
- Move edge-case coverage: `tests/Functional/Tree/Uno/MoveEdgeCaseTest.php` and
  `tests/Functional/Tree/Multi/MoveEdgeCaseTest.php` (moving a node into its own descendant/self throws,
  no-op re-append keeps bounds stable, cross-tree sub-tree relocation propagates `tree_id`, back-and-forth
  moves keep bounds valid)

## [6.0.0](https://github.com/efureev/laravel-trees/compare/v5.4.0...v6.0.0) (2026-06-05)

### Changed

- Raised minimum requirements to `PHP >= 8.4` and `Laravel >= 13` (`illuminate/*: ^13.0`)
- Updated dev stack: `phpunit/phpunit: ^13.0`, `orchestra/testbench: ^11.0`, `phpstan/phpstan: ^2.2`,
  `efureev/support: ^5.0`
- Migrated PHPUnit configuration to the 13.0 schema; coverage artifacts moved to `./storage/coverage`
- Made `.phpcs.xml` compatible with `squizlabs/php_codesniffer` 4.0

### Added

- Docker-based test environment with PostgreSQL 18 (`docker-compose.yml`, `.docker/Dockerfile`, `.dockerignore`)
- Composer script `test:docker` to run the suite inside Docker

### Removed

- Dropped support for `Laravel 11/12` and `PHP 8.2/8.3`
- Removed obsolete Travis CI configuration (`.travis.yml`)
- Removed dead backward-compatibility check `method_exists($this, 'usesUniqueIds')` in `UseTree`

## [5.4.0](https://github.com/efureev/laravel-trees/compare/v5.3.0...v5.4.0) (2025-08-26)

### Added

- Method `parentsByModelId` for Query Builder. It allows you to get all parents of a model by its id (Without a main
  model). If you know `id` - you can select a list of parents. (Only 1 Query instead of 2)
- Method `columnWithTbl` for Query Builder. It allows you to get a column with a table name

## [5.3.0](https://github.com/efureev/laravel-trees/compare/v5.2.1...v5.3.0) (2025-03-08)

### Added

- Healthy Checkers

### Removed

- Remove `Healthy` trait

## [5.0.0-rc1](https://github.com/efureev/laravel-trees/compare/v4.0.0...v5.0.0-rc1) (2024-04-01)

### Added

- Full Code Refactoring
- Codebase has Break Changes
- Added `ULID` type for PK and TreeId

### Fixed

- Fixed hidden use cases
- [Delete Node] When deleting nodes with children (with the strategy of transferring children to the parent), all
  children-nodes were incorrectly updated, except for the first one
- Some fixed on softDelete

## [4.0.0](https://github.com/efureev/laravel-trees/compare/v3.8.2...v4.0.0) (2024-03-14)

### Added

- Added support `Laravel 11`
- Added support `PHP 8.3`

### Removed

- Removed support `Laravel 10.*`, `9.*`, `8.*```
- Removed support PHP `8.0`, `8.1`

## [3.8.2](https://github.com/efureev/laravel-trees/compare/v3.8.1...v3.8.2) (2023-09-11)

### Fixed

- On `DeleteWithChildren` in SoftDelete-models don't shifted offsets

## [3.8.1](https://github.com/efureev/laravel-trees/compare/v3.8.0...v3.8.1) (2023-08-19)

### Fixed

- Soft deleted models is now updating tree attributes (Before not)

## [3.8.0](https://github.com/efureev/laravel-trees/compare/v3.7.0...v3.8.0) (2023-03-20)

### Added

- Added support Laravel 10

## [3.7.0](https://github.com/efureev/laravel-trees/compare/v3.6.0...v3.7.0) (2022-08-17)

### Added

- Added support PHP `8.1`

## [3.6.0](https://github.com/efureev/laravel-trees/compare/v3.5.3...v3.6.0) (2022-04-27)

### Added

- Added restore with parents method

## [3.5.3](https://github.com/efureev/laravel-trees/compare/v3.5.2...v3.5.3) (2022-03-13)

### Added

- Support Laravel 9

## [3.5.2](https://github.com/efureev/laravel-trees/compare/v3.5.1...v3.5.2) (2022-02-03)

### Fixed

- You can append non-multi-tree-child to multi-tree-root
- Restore method

## [3.5.0](https://github.com/efureev/laravel-trees/compare/v3.4.1...v3.5.0) (2021-11-23)

### Fixed

- Now, models with `SoftDeletes` don't recalculate after deleting
- Fixed many bugs related to `Soft Delete` and `Restore`
