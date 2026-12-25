# Use Case Matrix

> Everything you can do to a tree, on which kind of model, and the test that proves it. The same cases with
> code, the tree before and the tree after are [described one by one](./use-cases/README.md).

## How to read it

| Mark | Means |
|---|---|
| ✓ | works as described |
| ✗ | refused with an exception, and not a row is written |
| ⚠ | goes past the package and breaks the tree; the repair mends it |
| – | does not apply to this kind of model |

The four columns are kinds of models: one tree in the table or many, and "trash" for a model that uses
`SoftDeletes`. Every cell is run against each of the models of its kind:

| Kind | Models it is run against |
|---|---|
| One tree | integer key, UUID, ULID, a key not called `id`, renamed tree columns |
| One tree, trash | integer key and `SoftDeletes` |
| Many trees | integer key, UUID, ULID, a key not called `id`, tree columns that need quoting |
| Many trees, trash | integer key and `SoftDeletes` |

A case states the tree before and the tree after. After every step the whole table is numbered from
scratch and compared, and with many trees a second tree stands next to the one at work and has to
come out untouched.

The first cell of a row is a test group, so a row can be run on its own:

```shell
vendor/bin/phpunit --no-coverage --group M08
```

`UseCaseMatrixTest` compares this page with the tests: a row without a test, a test without a row, a
cell that says something else, or a public method without a case fails the build.

---

## Creating

[With code](./use-cases/Creating.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| C01 | The first root | `makeRoot()->save()` | ✓ | ✓ | ✓ | ✓ |
| C02 | The first root, in one call | `saveAsRoot()` | ✓ | ✓ | ✓ | ✓ |
| C03 | The last child of a node | `appendTo($parent)->save()` | ✓ | ✓ | ✓ | ✓ |
| C04 | The first child of a node | `prependTo($parent)->save()` | ✓ | ✓ | ✓ | ✓ |
| C05 | Before a sibling | `insertBefore($sibling)->save()` | ✓ | ✓ | ✓ | ✓ |
| C06 | After a sibling | `insertAfter($sibling)->save()` | ✓ | ✓ | ✓ | ✓ |
| C07 | By the parent column alone | `parent_id = $id`, `save()` | ✓ | ✓ | ✓ | ✓ |
| C08 | Through the relation | `children()->create()`, `children()->save()` | ✓ | ✓ | ✓ | ✓ |
| C09 | Several, through a parent loaded once | `appendTo($parent)` in a loop | ✓ | ✓ | ✓ | ✓ |
| C10 | A chain twelve levels deep | `appendTo($previous)->save()` | ✓ | ✓ | ✓ | ✓ |
| C11 | Next to or inside a node that is not saved | any of the four places | ✗ | ✗ | ✗ | ✗ |
| C12 | Under a `parent_id` that names no node | `save()` | ✗ | ✗ | ✗ | ✗ |
| C13 | Beside a root | `insertBefore($root)`, `insertAfter($root)` | ✗ | ✗ | ✗ | ✗ |
| C14 | Many at once | `children()->createMany()` | ✓ | ✓ | ✓ | ✓ |
| C15 | Unless it is there | `firstOrCreate()` with a `parent_id` | ✓ | ✓ | ✓ | ✓ |
| C16 | A copy: beside the original, or where you put it | `replicate()` | ✓ | ✓ | ✓ | ✓ |
| C20 | One more root: another tree where there may be many | `makeRoot()->save()` | ✗ | ✗ | ✓ | ✓ |
| C21 | With no place given: a root where there may be many | `save()`, `create()` | ✗ | ✗ | ✓ | ✓ |
| C22 | A root in a tree of your choice | `setTree($id)->makeRoot()->save()` | ✗ | ✗ | ✓ | ✓ |
| C23 | A root in a tree that has one | `setTree($taken)->makeRoot()->save()` | – | – | ✗ | ✗ |

## Moving

[With code](./use-cases/Moving.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| M01 | Every node to every place next to and inside every other | all four places, tried one by one | ✓ | ✓ | ✓ | ✓ |
| M02 | The same through objects loaded before somebody else's write | all four places, tried one by one | ✓ | ✓ | ✓ | ✓ |
| M03 | Swap with a sibling | `up()`, `down()` | ✓ | ✓ | ✓ | ✓ |
| M04 | Swap at the edge, where there is nobody: `false` | `up()`, `down()` | ✓ | ✓ | ✓ | ✓ |
| M05 | By the parent column | `parent_id = $id`, `save()` | ✓ | ✓ | ✓ | ✓ |
| M06 | Through the relation | `parent()->associate($parent)`, `save()` | ✓ | ✓ | ✓ | ✓ |
| M07 | Together with another change | `fill([...])->appendTo($parent)->save()` | ✓ | ✓ | ✓ | ✓ |
| M08 | Under the parent it has: nothing with `save()`, a move with `forceSave()` | `insertBefore($sibling)->forceSave()` | ✓ | ✓ | ✓ | ✓ |
| M09 | One object, again and again | without `refresh()` in between | ✓ | ✓ | ✓ | ✓ |
| M10 | Into its own branch | any place, or `parent_id` | ✗ | ✗ | ✗ | ✗ |
| M11 | Beside a root | `insertBefore($root)`, `insertAfter($root)` | ✗ | ✗ | ✗ | ✗ |
| M12 | To a node that is not saved or not there | any place, or `parent_id` | ✗ | ✗ | ✗ | ✗ |
| M13 | A node whose row is gone | `appendTo($parent)->save()` | ✗ | ✗ | ✗ | ✗ |
| M14 | Another attribute changed, the object out of date: no move | `save()` | ✓ | ✓ | ✓ | ✓ |
| M15 | Several nodes through the relation | `children()->saveMany($nodes)` | ✓ | ✓ | ✓ | ✓ |
| M16 | A node looked up by something else | `updateOrCreate()` with a `parent_id` | ✓ | ✓ | ✓ | ✓ |
| M20 | Out of its tree, to be a root, branch and all | `makeRoot()->save()`, `saveAsRoot()` | ✗ | ✗ | ✓ | ✓ |
| M21 | The same by the parent column | `parent_id = null`, `save()` | ✗ | ✗ | ✓ | ✓ |
| M22 | The same into a tree of your choice | `setTree($id)->makeRoot()->save()` | – | – | ✓ | ✓ |
| M23 | The same into a tree that has a root | `setTree($taken)->makeRoot()->save()` | – | – | ✗ | ✗ |
| M24 | Every node, a root included, to every place in another tree | all four places, tried one by one | – | – | ✓ | ✓ |
| M25 | To another tree by the parent column | `parent_id = $id`, `save()` | – | – | ✓ | ✓ |
| M26 | A whole tree to a new tree id | `$root->setTree($id)->save()` | – | – | ✓ | ✓ |
| M27 | A whole tree to an id that is taken | `$root->setTree($taken)->save()` | – | – | ✗ | ✗ |
| M28 | A single node to another tree id | `$node->setTree($id)->save()` | – | – | ✗ | ✗ |

## Deleting

[With code](./use-cases/Deleting.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| D01 | A node and everything below it, every node in turn | `deleteWithChildren()` | ✓ | ✓ | ✓ | ✓ |
| D02 | The children up to the parent, every node in turn | `moveChildrenToParent()` | ✓ | ✓ | ✓ | ✓ |
| D03 | The children of a root, which has no parent | `moveChildrenToParent()` | ✗ | ✗ | ✗ | ✗ |
| D04 | A root with children | `delete()` | ✗ | ✗ | ✗ | ✗ |
| D05 | A whole tree | `$root->deleteWithChildren()` | ✓ | ✓ | ✓ | ✓ |
| D08 | A root with nothing below it | `delete()`, `forceDelete()` | ✗ | ✗ | ✓ | ✓ |
| D10 | A node, its children going to its parent, every node in turn | `delete()` | ✓ | – | ✓ | – |
| D11 | Everything below a node, every node in turn | `removeDescendants()` | ✓ | – | ✓ | – |
| D12 | By key | `destroy($keys)` | ✓ | – | ✓ | – |
| D13 | A collection, node by node | `$nodes->each->delete()` | ✓ | – | ✓ | – |
| D14 | A branch that the object has deleted already | `$node->deleteWithChildren()` | ✗ | ✗ | ✗ | ✗ |

D01, D02, D10 and D11 are done twice for each node: through an object just read, and through one that
was read before somebody else's write.

## The trash

[With code](./use-cases/Trash.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| R01 | A trashed node keeps its place and its children | `delete()` | – | ✓ | – | ✓ |
| R02 | A branch goes to the trash as a whole | `deleteWithChildren(false)` | – | ✓ | – | ✓ |
| R03 | Everything below a node goes to the trash | `removeDescendants()` | – | ✓ | – | ✓ |
| R04 | Back from the trash, alone | `restore()` | – | ✓ | – | ✓ |
| R05 | Back with everything above | `restoreWithParents()` | – | ✓ | – | ✓ |
| R06 | Back with everything below | `restoreWithDescendants()` | – | ✓ | – | ✓ |
| R07 | Back with what was trashed since a moment | `restoreWithDescendants($since)` | – | ✓ | – | ✓ |
| R08 | Back into a tree that has changed meanwhile | `restoreWithDescendants()` | – | ✓ | – | ✓ |
| R09 | A branch moves with the trashed nodes in it | `appendTo($parent)->save()` | – | ✓ | – | ✓ |
| R10 | A swap steps over a trashed sibling | `up()`, `down()` | – | ✓ | – | ✓ |
| R11 | A purged node hands its children over, trashed ones too | `forceDelete()` | – | ✓ | – | ✓ |
| R12 | A branch is purged with the trashed nodes in it | `deleteWithChildren()` | – | ✓ | – | ✓ |
| R13 | A living root above trashed children is purged | `forceDelete()` | – | ✗ | – | ✗ |
| R14 | Trashed relatives are read | `childrenWithTrashed`, `parentWithTrashed` | – | ✓ | – | ✓ |
| R15 | A trashed tree is purged row by row; the root of a single tree takes `deleteWithChildren()` | `onlyTrashed()->get()->each->forceDelete()` | – | ✓ | – | ✓ |
| R16 | A node is added to a trashed branch, another moved there | `appendTo($trashed)->save()` | – | ✓ | – | ✓ |
| R17 | A listener calls a restore off | `restoring` returns `false` | – | ✓ | – | ✓ |
| R18 | A branch is trashed around a node that was in the trash already, which keeps its date | `removeDescendants()`, `deleteWithChildren(false)` | – | ✓ | – | ✓ |
| R19 | A purge that was refused does not turn the next delete into one | `forceDelete()`, `isForceDeleting()` | – | ✓ | – | ✓ |
| R20 | The sibling next to a trashed one: the adjacent, and the closest living | `nextSibling()`, `nextSiblings()->defaultOrder()->first()` | – | ✓ | – | ✓ |

## Reading

[With code](./use-cases/Reading.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| Q01 | The way up to the root | `parent`, `ancestors`, `parents()`, `parentsBuilder()`, `parentByLevel()`, `getRoot()` | ✓ | ✓ | ✓ | ✓ |
| Q02 | The way up from a key | `parentsByModelId($id)` | ✓ | ✓ | ✓ | ✓ |
| Q03 | Everything below | `children`, `descendants` | ✓ | ✓ | ✓ | ✓ |
| Q04 | Everything below, to a depth | `descendantsQuery($level)` | ✓ | ✓ | ✓ | ✓ |
| Q05 | The siblings | `siblings()`, `prevSibling()`, `nextSiblings()` and the like | ✓ | ✓ | ✓ | ✓ |
| Q06 | Nothing stands beside a root in its tree | `prevSiblings()`, `nextSiblings()` | ✓ | ✓ | ✓ | ✓ |
| Q07 | The nodes before and after, anywhere | `prev()`, `next()`, `prevNodes()`, `nextNodes()` | ✓ | ✓ | ✓ | ✓ |
| Q08 | The leaves | `leaves()`, `leaf()` | ✓ | ✓ | ✓ | ✓ |
| Q09 | One slice of the tree | `root()`, `notRoot()`, `byLevel()`, `toLevel()`, `byParent()` | ✓ | ✓ | ✓ | ✓ |
| Q10 | A branch as a condition in a query | `whereDescendantOf()`, `whereAncestorOf()` | ✓ | ✓ | ✓ | ✓ |
| Q11 | Nodes by what they have, and how much | `has()`, `whereHas()`, `doesntHave()`, `withCount()` | ✓ | ✓ | ✓ | ✓ |
| Q12 | Relations of many nodes, one query each | `with([...])` | ✓ | ✓ | ✓ | ✓ |
| Q13 | Another order | `defaultOrder(SORT_DESC)`, `reorder('title')` | ✓ | ✓ | ✓ | ✓ |
| Q14 | What a node knows about itself | `isRoot()`, `isLeaf()`, `isDescendantOf()`, `getBounds()` and the like | ✓ | ✓ | ✓ | ✓ |
| Q15 | A branch of a node that is not there | `whereDescendantOf($absent)` | ✗ | ✗ | ✗ | ✗ |
| Q16 | The position, whatever the columns are called | `leftValue()`, `leftAttribute()` and the like | ✓ | ✓ | ✓ | ✓ |
| Q20 | One tree out of many | `byTree($id)`, `root()` | – | – | ✓ | ✓ |
| Q21 | The siblings of a root: none, or the other roots | `$root->siblings()` | ✓ | ✓ | ✓ | ✓ |
| Q22 | Nodes by what their relatives have | `has('children.descendants')`, `has('parent.ancestors')` | ✓ | ✓ | ✓ | ✓ |
| Q23 | The way up from a key, with a condition on top | `parentsByModelId($id)->where(...)`, `->byLevel($level)` | ✓ | ✓ | ✓ | ✓ |
| Q24 | A branch page by page | `descendants()->lazyById()`, `children()->chunkById()` | ✓ | ✓ | ✓ | ✓ |
| Q25 | Relations that load themselves | `Model::automaticallyEagerLoadRelationships()` | ✓ | ✓ | ✓ | ✓ |

## Collections and tables

[With code](./use-cases/Collections.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| T01 | A flat result becomes a tree, without a query | `toTree()` | ✓ | ✓ | ✓ | ✓ |
| T02 | A branch of it, by node or by key | `toTree($node)`, `toTree('5')` | ✓ | ✓ | ✓ | ✓ |
| T03 | Back up from a leaf, without a query | `toTree(setParentRelations: true)` | ✓ | ✓ | ✓ | ✓ |
| T04 | A few deep nodes become breadcrumbs, in one query | `toBreadcrumbs()` | ✓ | ✓ | ✓ | ✓ |
| T05 | The roots of a result | `getRoots()` | ✓ | ✓ | ✓ | ✓ |
| T06 | An empty result | any of these | ✓ | ✓ | ✓ | ✓ |
| T07 | A tree in the console | `Table::fromModel()`, `fromTree()`, `fromQuery()` | ✓ | ✓ | ✓ | ✓ |
| T08 | The missing nodes in between | `fillMissingIntermediateNodes()`, `linkNodes()` | ✓ | ✓ | ✓ | ✓ |
| T09 | A table of a collection at hand | `setCollection()`, `setOutput()`, `hideLevel()` | ✓ | ✓ | ✓ | ✓ |
| T10 | A branch in the console | `Table::fromModel($node)` | ✓ | ✓ | ✓ | ✓ |

## Checking and repairing

[With code](./use-cases/Repairing.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| H01 | A sound tree: no errors, nothing changed | `HealthyChecker`, `fixTree()`, `fixMultiTree()` | ✓ | ✓ | ✓ | ✓ |
| H02 | Bounds and levels written past the model | `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H03 | An import that has the parent links alone | `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H04 | A branch whose parent is gone hangs from the root, whole | `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H05 | Parents in a circle | `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H06 | One branch | `fixSubTree($node)` | ✓ | ✓ | ✓ | ✓ |
| H07 | A node deleted through a query | `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H08 | An empty table | `HealthyChecker`, `fixTree()` | ✓ | ✓ | ✓ | ✓ |
| H09 | Room made by hand | `makeGap($left, $width)` | ✓ | ✓ | ✓ | ✓ |
| H10 | Every tree, with a count for each | `fixMultiTree()` | – | – | ✓ | ✓ |
| H11 | A branch filed under another tree | `fixMultiTree()` | – | – | ✓ | ✓ |
| H12 | A branch, through an object loaded before somebody else's write | `fixSubTree($node)` | ✓ | ✓ | ✓ | ✓ |
| H13 | Damage that uses every number once: nodes astride one another, a node inside one that is not its parent, a root that is not at level 0 | `HealthyChecker`, `fixTree($root)` | ✓ | ✓ | ✓ | ✓ |
| S01 | The tree columns, added and dropped | `Migrate::columnsFromModel()`, `dropColumns()` | ✓ | ✓ | ✓ | ✓ |

## Listeners and transactions

[With code](./use-cases/Listeners.md)

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| E01 | An insert called off, then allowed | `creating` returns `false` | ✓ | ✓ | ✓ | ✓ |
| E02 | A move called off, then allowed | `updating` returns `false` | ✓ | ✓ | ✓ | ✓ |
| E03 | A delete called off: the children stay where they are | `deleting` returns `false` | ✓ | ✓ | ✓ | ✓ |
| E04 | A listener that throws | any of the three | ✓ | ✓ | ✓ | ✓ |
| E05 | A listener that deletes the children first | `deleting`, `deleteWithChildren()` | ✓ | ✓ | ✓ | ✓ |
| E06 | A listener that adds a node to the tree, or moves the target | `creating` | ✓ | ✓ | ✓ | ✓ |
| E07 | A listener that adds a node to the tree | `updating` | ✓ | ✓ | ✓ | ✓ |
| E08 | A listener that adds a node to the tree, or a child to the node | `deleting` | ✓ | ✓ | ✓ | ✓ |
| E09 | A row the database ignores | `saveOrIgnore()` | ✓ | ✓ | ✓ | ✓ |
| E10 | A transaction rolled back: insert, move, delete | `DB::transaction()` | ✓ | ✓ | ✓ | ✓ |
| E11 | A row the database refuses, in a transaction | `saveOrFail()` | ✓ | ✓ | ✓ | ✓ |
| E12 | A listener that saves the node once more, for a slug made of its key, or places it itself | `created`, `saved` | ✓ | ✓ | ✓ | ✓ |
| E13 | A listener that saves the node that is being deleted | `deleting`; `forceDelete()`, `deleteWithChildren()` | ✓ | ✓ | ✓ | ✓ |
| E14 | A listener that chooses the parent | `parent_id = $id` in `creating` and `updating` | ✓ | ✓ | ✓ | ✓ |
| E15 | A node whose delete was called off is saved afterwards | `save()`, `saveQuietly()` | ✓ | ✓ | ✓ | ✓ |
| E16 | A counter raised after a move that was called off | `increment()` | ✓ | ✓ | ✓ | ✓ |
| E17 | A listener that adds a node to the tree another one is leaving | `updating`, `makeRoot()->save()` | – | – | ✓ | ✓ |
| E18 | A listener that gives a new node its parent, or its tree | `parent_id = $id`, `tree_id = $id` in `creating` | – | – | ✓ | ✓ |
| E19 | A listener that starts a tree while another is started | `creating`, `makeRoot()->save()` | – | – | ✓ | ✓ |

## Past the package

All the work is done by the events of the model, so a write without them leaves the tree alone.

| ID | Use case | How | One tree | One tree, trash | Many trees | Many trees, trash |
|---|---|---|---|---|---|---|
| L01 | A quiet delete leaves a hole | `deleteQuietly()`, `forceDeleteQuietly()` | ⚠ | ⚠ | ⚠ | ⚠ |
| L02 | A quiet change of the parent changes the column alone | `saveQuietly()` | ⚠ | ⚠ | ⚠ | ⚠ |
| L03 | A node can not be created quietly: the database wants its bounds | `saveQuietly()` | ⚠ | ⚠ | ⚠ | ⚠ |

---

## Models of their own

[With code](./use-cases/OwnModels.md)

These need a model or a setup that the shapes above do not have.

| ID | Use case | Test |
|---|---|---|
| K01 | A `ChildrenHandler` of your own | `DeleteStrategyTest::aCustomChildrenHandlerReplacesTheDefault` |
| K02 | A `DeleteStrategy` of your own | `DeleterStrategyTest::aCustomDeleterReplacesTheDefault` |
| K03 | A strategy or a generator that is not one is refused | `BrokenStrategyTest::aDeleterThatIsNotAStrategyIsRefused`, `BrokenStrategyTest::aChildrenHandlerThatIsNotAStrategyIsRefused`, `BadGeneratorTest::aGeneratorThatIsNotOneIsRefused` |
| K04 | A model that refuses to delete a node with children | `ExtensionPointsTest::theDeletingHookCanRefuseTheDelete` |
| K05 | A plain save that creates the root | `ExtensionPointsTest::setRootAttributeMakesAPlainSaveCreateTheRoot` |
| K06 | Restore routines of your own | `RestoreTest::theRestoreRoutinesCanBeReplacedByTheModel` |
| K07 | Many trees and no generator of ids | `NoGeneratorTest::aRootWithoutATreeIdIsRefused`, `NoGeneratorTest::aRootWithAnExplicitTreeIdIsAccepted` |
| K08 | Trees narrowed by attributes, `getScopeAttributes()` | `ScopedQueryTest::theScopeAttributeReachesTheQuery`, `ScopedQueryTest::theScopeAttributeReachesAnEagerLoad`, `ScopedQueryTest::aNodeIsCreatedByParentIdBeforeItsScopeIsFilledIn` |
| K09 | A model on another connection | `ConnectionTest::theShiftRunsOnTheModelsOwnConnection`, `ConnectionTest::theTreeIsBuiltCorrectlyOnAnotherConnection` |
| K10 | A delete that cascades through the models | `CascadingDeleteTest::aCascadeTakesTheWholeBranch` |
| K11 | Two writers at once: a broken tree, in transactions as well; with a lock on the root the second one waits | `ConcurrencyTest::twoWritersWithoutATransactionCorruptTheTree`, `ConcurrencyTest::aTransactionKeepsTheSecondWriterOut`, `ConcurrencyTest::aWriterWhoCameWhileAListenerRanIsReckonedWith`, `ConcurrencyTest::aTransactionAloneDoesNotKeepThemApart`, `ConcurrencyTest::aLockOnTheRootDoes` |
| K12 | Large and deep trees | `LargeTreeTest::theShiftReachesTheFarEndOfALargeTree`, `LargeTreeTest::aDeepChainIsWalkedWithoutRunningOutOfStack`, `LargeTreeTest::aMillionNodesAcrossTenTrees` |
| K13 | A model, or a trait next to the package's, that overrides methods of Eloquent, or writes its row with statements of its own | `ModelOverridesTest::aModelThatOverridesEloquentKeepsItsTree`, `ModelOverridesTest::aConditionOnTheUpdateDecidesOnTheMoveAsWell`, `ModelOverridesTest::aConditionOnTheDeleteLeavesTheBranchAlone`, `ModelOverridesTest::aConditionOnTheDeleteLeavesALeafAlone`, `ModelOverridesTest::theValuesTheModelInsertsAreItsOwn`, `ModelOverridesTest::aDeleteByAQueryOfTheApplicationsMovesNoChildren`, `OwnStatementsTest::aMoveWrittenByTheModelItselfIsMade`, `OwnStatementsTest::anOrderWrittenByTheModelItselfIsKept`, `OwnStatementsTest::aMoveTheModelDidNotWriteIsNotMade`, `OwnStatementsTest::aDeleteMadeByTheModelItselfHandsTheChildrenOver`, `OwnStatementsTest::aRowThatIsMarkedInsteadKeepsItsPlace`, `OwnStatementsTest::aValueThatIsNeverTheSameTwiceDoesNotHoldTheMoveUp`, `OwnStatementsTest::aRevisionRaisedByTheUpdateItselfGoesAlongWithTheMove`, `OwnStatementsTest::aCounterRaisedByAQueryIsNotTheUpdate`, `OwnStatementsTest::aVersionRaisedWithACounterGoesAlongWithTheMove`, `OwnStatementsTest::aParentGivenByAListenerIsHeededWithTheVersionRaisedFirst`, `OwnStatementsTest::aSecondRootWrittenByTheModelItselfIsReported`, `OwnStatementsTest::aRowThatIsGoneByNowIsNotFollowed`, `OptimisticLockTest::aRowThatSomebodyElseHasChangedKeepsItsPlace`, `OptimisticLockTest::aDeleteGoesByTheRowAsItIsNow` |
| K14 | A listener called ahead of the package's: registered in `booting()`, or by a trait named before `UseTree` | `EarlyListenerTest::aNodeAddedAheadOfTheMoveIsReckonedWith`, `EarlyListenerTest::aNodeSavedAheadOfItsDeleteHandsItsChildrenOver`, `EarlyListenerTest::theFirstRootIsSavedAgain`, `EarlyListenerTest::aNodeIsSavedAgainWhereItWasPut`, `EarlyListenerTest::aBranchSavedAheadOfItsDeleteGoesAsAWhole`, `EarlyListenerTest::nodesAddedAheadOfTheGapBeingClosedAreReckonedWith`, `EarlyListenerTest::aRowThatIsPlacedAfterTheInsertIsPlacedBeforeItIsSavedAgain`, `EarlyListenerTest::theParentIsAmongTheChanges`, `EarlyListenerTest::aListenerThatAnswersDoesNotKeepThePackageFromItsWork`, `EarlyListenerTest::aListenerThatAnswersDoesNotLetARootGoFromAboveItsChildren`, `EarlyListenerTest::anAnswerToUpdatingDoesNotKeepThePackageFromReadingTheTarget`, `EarlyListenerTest::aNodeSavedAgainAfterItsMoveStaysWhereItWasPut`, `PromotionHeardTest::anAnswerAheadOfThePackageDoesNotKeepANodeFromBecomingARoot`, `EarlyListenerTest::anAnswerToSavingDoesNotKeepANodeFromFollowingItsParentColumn`, `EarlyListenerTest::aNodeTheListenerHasMovedChangesPlacesWithItsSibling`, `EarlyListenerTest::aForcedSaveLeavesANodeWhereTheListenerHasPutIt`, `ListenerCombinationsTest::aParentGivenAheadOfThePackageDoesNotStayWithARoot`, `EarlyListenerTest::aForcedSaveDoesNotForceTheOnesAfterIt`, `EarlyListenerTest::aQueryOfTheListenersForTheSameColumnsIsNotTheUpdate`, `EarlyListenerTest::aRowPlacedAfterTheInsertIsNotPlacedAgainByTheNextSave` |
| K15 | A constraint of the database refuses a node or a delete, with no transaction | `RefusedByTheDatabaseTest::createOrFirstThatFindsTheNodeLeavesNoRoom`, `RefusedByTheDatabaseTest::aRefusedNodeLeavesNoRoom`, `RefusedByTheDatabaseTest::aTransactionIsLeftToWhoeverOpenedIt`, `RefusedByTheDatabaseTest::aRefusedDeleteLeavesTheChildrenWhereTheyWere`, `RefusedByTheDatabaseTest::aRefusedBranchStays` |
| K16 | A target, or the node itself, with changes that are still to be saved, its key among them | `UnsavedEditsTest::theTargetKeepsWhatIsStillToBeSaved`, `UnsavedEditsTest::thePlaceOfTheTargetIsNotAnEdit`, `UnsavedEditsTest::aKeyStillToBeSavedIsNotTheOneOfTheRow`, `UnsavedEditsTest::theChildrenGoByTheKeyOfTheRow`, `UnsavedEditsTest::aListenerFindsTheRowUnderItsNewKey`, `UnsavedEditsTest::aCopyDoesNotWriteToTheRowItWasReadFrom`, `UnsavedEditsTest::aNodeKnowsItselfUnderItsNewKey`, `UnsavedEditsTest::aKeyMayBeAnObject`, `UnsavedEditsTest::aCopyFindsItsPlaceBesideItsSource` |
| K17 | Reads that go to a replica, which has not caught up | `ReadReplicaTest::aWriteDoesNotRestOnTheReplica`, `ReadReplicaTest::aTakenTreeIsTakenWhateverTheReplicaSays`, `ReadReplicaTest::aRepairLooksTheNodeUpWhereItWasWritten` |
| K18 | What the migration makes: the indexes, and a table in a schema of its own, `shop.nodes` | `MigratedTableTest::aTableInASchemaOfItsOwnGetsItsIndexes`, `MigratedTableTest::theIndexesCoverWhatIsLookedUp` |
| K19 | A table that has rows already becomes a tree, or several | `MigratedTableTest::aTableWithRowsBecomesATree`, `MigratedTableTest::aTableWithRowsBecomesSeveralTrees` |
| K20 | Keys declared the ways Laravel has: `HasUuids` next to `UseTree`, the `Table` attribute, a public UUID beside an integer key | `MigratedTableTest::theParentIsOfTheTypeOfTheKeyRatherThanOfAnotherId`, `MigratedTableTest::theTypeOfTheKeyIsKnownInTime`, `MigratedTableTest::aKeyOfTheApplicationsOwnMakingIsAString` |
| K21 | Two roots in one tree, left by an older version, are taken apart | `OneRootPerTreeTest::twoRootsAreTakenApart` |
| K22 | A model with an order, a column that counts and a table prefix, checked and repaired | `DecoratedModelTest::aHealthyTreeIsToldFromABrokenOne` |
| K23 | A write rewrites no row it has no business with, and an eager load reads none | `UntouchedRowsTest::anInsertWritesWhatComesAfterItAndWhatItIsIn`, `UntouchedRowsTest::aMoveWritesWhatLiesInBetween`, `UntouchedRowsTest::aSaveThatIsNotAboutTheTreeTakesOneStatement`, `UntouchedRowsTest::anEagerLoadReadsTheRelativesAlone` |
| K24 | What a restore, or the delete of a branch, tells the object and the listeners | `RestoreTest::aRestoredObjectIsAsGoodAsAReadOne`, `RestoreTest::aRestoreMovesNothing`, `RestoreTest::everyListenerHearsOfADeletedBranch` |
| K25 | A form that sends along the parent the row has already | `StaleParentTest::theParentTheRowHasAlreadyIsNotAMove` |
| K26 | A root that is written with `saveOrIgnore()` | `OneRootPerTreeTest::aRootThatIsSavedOrIgnoredKeepsTheTreeItWasGiven` |
| K27 | A counter raised amid a save, or after one that was refused | `CounterTest::aCounterRaisedAmidASaveLeavesTheMoveToIt`, `CounterTest::aCounterDoesNotCarryOutAReorderThatWasCalledOff`, `CounterTest::aCounterLeavesTheMoveTheDatabaseRefused`, `CounterTest::aCounterHasNothingToDoWithARefusedTarget`, `CounterTest::aCounterThatMayFailLetsNoImpossibleMoveThrough`, `CounterTest::aCounterRaisedByACounterLeavesTheMoveToTheSave`, `CounterTest::aCounterIsToldFromTheSaveWhateverTheEventsGoThrough`, `CounterTest::aCounterDoesNotWriteTheNewKey`, `CounterTest::aCounterDoesNotCarryOutAReorderThatIsCalledOffAfterIt` |
| K28 | A transaction that is run again: `DB::transaction($callback, 3)` | `SecondAttemptTest::aMoveIsMade`, `SecondAttemptTest::aBranchIsDeleted`, `SecondAttemptTest::aNodeIsDeletedAndItsChildrenStay`, `SecondAttemptTest::aNodeIsInserted` |
| K29 | A tree started by a listener, or the node moved by it, while the node becomes a root | `OneRootPerTreeTest::aTreeStartedWhileANodeIsPromotedIsAnother`, `PromotionHeardTest::aTreeStartedMeanwhileKeepsItsId`, `PromotionHeardTest::soDoesOneStartedWhileARootIsInserted`, `PromotionHeardTest::aTreeAskedForByItsIdIsRefusedOnceItIsTaken`, `PromotionHeardTest::aNodeTheListenerHasMovedLeavesTheTreeItIsIn`, `PromotionHeardTest::anIdPickedTwiceIsNotOneThatWasAskedFor` |
| K30 | Where a node goes, how the model writes its row and what a listener does meanwhile, each with each | `ListenerCombinationsTest::theTreeIsSoundWhateverComesTogether`, `ListenerCombinationsTest::aRowWrittenByTheModelItselfIsFollowedToTheParentItNames`, `ListenerCombinationsTest::aRowThatNamesAnImpossibleParentIsReported`, `ListenerCombinationsTest::aPlaceBesideARootIsRefusedAllTheSame`, `ListenerCombinationsTest::aNewTitleMovesNothingInABrokenTree`, `ListenerCombinationsTest::aRowIsNotTakenToLieWhereItsNumbersWouldFit`, `ListenerCombinationsTest::aRowThatIsInItsPlaceIsLeftThere` |

---

## What 7.1 fixed

One row for each defect, and the tests that fail on 7.0.0 because of it. A test named by a bare ID is
a row of the matrix above.

| ID | On 7.0.0 | Test |
|---|---|---|
| F01 | Moving a node through an object loaded before somebody else's write scattered the tree | `StaleNodeTest::aStaleNodeMovesFromWhereItReallyIs` |
| F02 | `removeDescendants()` through such an object deleted other nodes | `StaleNodeTest::removingTheDescendantsOfAStaleNodeSparesItsNeighbours` |
| F03 | `moveChildrenToParent()` through such an object moved other nodes | `StaleNodeTest::liftingTheChildrenOfAStaleNodeSparesItsNeighbours` |
| F04 | `up()` and `down()` through such an object swapped with the wrong node | `StaleNodeTest::aStaleNodeSwapsWithTheSiblingItHasNow`, `StaleParentTest::itSwapsWithTheSiblingItHasNow` |
| F05 | A node placed beside a sibling that had moved got its old parent | `StaleNodeTest::aNodePlacedBesideAStaleTargetSharesItsParent`, `StaleNodeTest::aNewNodePlacedBesideAStaleTargetSharesItsParent` |
| F06 | "Moving" a node whose row was gone shifted the tree for nothing | `StaleNodeTest::aNodeWhoseRowIsGoneIsNotMoved` |
| F07 | A move back under the parent the object remembered moved the bounds and not `parent_id` | `StaleParentTest::itMovesBackUnderTheParentItRemembers`, `StaleParentTest::anotherChangedColumnDoesNotHideTheParent`, `StaleParentTest::aChildThatBecameARootIsHungBack`, `StaleParentTest::aRootThatBecameAChildIsPromotedAgain` |
| F08 | After a move of its own an object did not know its bounds, level or tree | `StaleParentTest::aMovedNodeKnowsWhereItIs`, `StaleParentTest::aNodeThatHasJustChangedTreesCanBeReordered`, `StaleParentTest::aRootKnowsTheTreeItWasGiven`, `StaleParentTest::aPromotedNodeKnowsItsTree` |
| F09 | A changed `parent_id` was written and the node stayed where it was | `ParentColumnTest::changingTheParentColumnMovesTheSubtree`, `ParentColumnTest::associatingAParentMovesTheNode`, `OneRootPerTreeTest::changingTheParentColumnMovesTheSubtreeToTheOtherTree`, `OneRootPerTreeTest::clearingTheParentColumnPromotesTheNode` |
| F10 | A `parent_id` that makes no sense was accepted | `ParentColumnTest::aNodeCanNotBecomeItsOwnDescendantThroughTheColumn`, `ParentColumnTest::aParentThatDoesNotExistIsRefusedForAnExistingNode`, `ParentColumnTest::clearingTheParentOnASingleTreeIsRefused`, `OneRootPerTreeTest::aNewNodeWithAParentThatDoesNotExistIsRefused`, `FailedSaveTest::aRefusedParentCanBeCorrected`, `FailedSaveTest::aRefusedParentIsForgottenByRefresh` |
| F11 | A node could be placed beside its own descendant or a node that is not saved | `RefusedTargetTest::aNodeCanNotBePlacedBesideItsOwnDescendant`, `RefusedTargetTest::aNodeCanNotBeMovedToANodeThatIsNotSaved` |
| F12 | One tree could get two roots | `OneRootPerTreeTest::aSecondRootInAnOccupiedTreeIsRefused`, `OneRootPerTreeTest::promotingIntoAnOccupiedTreeIsRefused`, `OneRootPerTreeTest::movingANodeBesideARootIsRefused` |
| F13 | `makeRoot()` on a root with another change moved it to a new tree id | `OneRootPerTreeTest::makeRootOnARootLeavesItInItsTree` |
| F14 | `setTree()` on a root took the root alone and left its branch behind | `OneRootPerTreeTest::aRootTakesItsTreeAlongToANewId` |
| F15 | `setTree()` on any other node tore it out of its tree | `OneRootPerTreeTest::aChildCanNotChangeTreeOnItsOwn`, `StaleParentTest::aRootThatBecameAChildCanNotChangeTreeOnItsOwn` |
| F16 | A node that had changed trees elsewhere was moved out of the wrong one | `OneRootPerTreeTest::aNodeThatChangedTreesElsewhereIsMovedFromTheTreeItIsIn` |
| F17 | `increment()` with a move pending changed the bounds and not `parent_id` | `FailedSaveTest::anIncrementDoesNotMoveTheNode` |
| F18 | An object the database had refused kept the tree id picked for it | `FailedSaveTest::aNewRootTheDatabaseRefusedPicksItsTreeAnew`, `FailedSaveTest::aRefusedTreeIdIsForgottenByRefresh`, `FailedSaveTest::aNewNodeTheDatabaseRefusedGoesWhereItsParentColumnSays` |
| F19 | A new tree could get the id of a trashed one | `TrashedTreeIdTest::aNewTreeDoesNotTakeTheIdOfATrashedOne` |
| F20 | `whereAncestorOf()` returned nodes of other trees | `OneRootPerTreeTest::whereAncestorOfStaysInsideTheTreeOfTheNode` |
| F21 | After `deleteWithChildren()`, called off or soft, the next delete of the object stranded the children | `DeleteWithChildrenStateTest::aVetoedSubtreeDeleteDoesNotTurnTheNextDeleteIntoOne`, `DeleteWithChildrenStateTest::aSoftDeletedSubtreeKeepsItsChildrenWhenTheNodeIsPurged` |
| F22 | An object did not know that it had been trashed, deleted or restored | `DeleteWithChildrenStateTest::theNodeKnowsItIsTrashedAndCanBeRestored`, `DeleteWithChildrenStateTest::theNodeKnowsItIsGone`, `DeleteWithChildrenStateTest::aRestoredNodeKnowsItIsNotTrashed` |
| F23 | `restoreWithDescendants()` through an object out of date missed its branch | `DeleteWithChildrenStateTest::aStaleNodeRestoresItsOwnSubtree` |
| F24 | `up()` and `down()` stopped at a trashed sibling | `DeleteWithChildrenStateTest::aNodeStepsOverATrashedSibling` |
| F25 | Purging a node with nothing but trashed children left them without a parent | R11, `TrashedTreeIdTest::aLivingRootIsNotPurgedFromUnderItsTrashedChildren` |
| F26 | A strategy that worked through the models left colliding bounds | `ChildrenHandoverTest::aHandlerMayMoveTheChildrenSomewhereElse`, `ChildrenHandoverTest::aHandlerMayDeleteTheDescendants`, `ChildrenHandoverTest::aDeleterMayRemoveTheRowsOfASoftDeletingModel`, `BranchTakenByHandlerTest::theRoomIsClosedOnce` |
| F27 | `Category::fixTree()` was an undefined method | H02 |
| F28 | `fixTree()` without a root numbered all the trees as one | `RepairTest::withoutARootEveryTreeIsRepaired` |
| F29 | `fixMultiTree()` skipped the nodes outside the bounds of their root | `RepairTest::aNodeOutsideTheRangeOfItsRootIsRepaired`, `RepairTest::aRootWithDamagedBoundsIsRepaired`, `RepairTest::aTreeWithoutARootIsRepaired` |
| F30 | The repair took a parent in another tree for one that is gone | `RepairTest::aRootInATreeOfItsOwnGetsItsBranchBack`, `RepairTest::repairingOneTreeRepairsTheOnesItsNodesAreScatteredOver`, `RepairTest::aCycleAcrossTreesEndsUpInOneOfThem`, `RepairTest::aBranchBelowACycleAcrossTreesIsRepaired` |
| F31 | The repair flattened the branch below a broken link | `RepairTest::anOrphanedBranchKeepsItsShape`, `RepairTest::anOrphanInABranchIsHungFromTheTopOfTheBranch`, `RepairTest::aCycleIsOpenedInOnePlace`, `RepairTest::aNodeBelowACycleStaysWhereItIsWhereverItComes` |
| F32 | `fixSubTree()` pulled in a sibling the branch overlapped | `RepairTest::aBranchThatOverlapsItsSiblingDoesNotSwallowIt` |
| F33 | `fixSubTree()` did not shift the trashed nodes along | `RepairSoftDeleteTest::growingABranchMovesTheTrashedNodesAfterIt` |
| F34 | The repair used what PHP 8.5 deprecates | `RepairSoftDeleteTest::repairRaisesNoDeprecations` |
| F35 | The repair replaced a parent that a global scope hid | `GlobalScopeTest::aTreeWithAHiddenParentIsNotRepaired` |
| F36 | The checks reported healthy nodes on a model with a global scope | `GlobalScopeTest::aHealthyTreeReadsAsHealthy`, `GlobalScopeTest::aRealDefectIsStillFound`, `GlobalScopeTest::rowsTheScopeHidesAreNotCounted` |
| F37 | `HealthyChecker` answered a class that is not a node with a `TypeError` | `GlobalScopeTest::somethingThatIsNotANodeIsNamedAsSuch` |
| F38 | `RootCheck` called an empty table broken, and a tree without a root sound | `EmptyTableTest::anEmptyTableIsHealthy`, `RepairTest::aTreeThatLostItsRootIsReported` |
| F39 | The integer type asked for the parent column was replaced | `BuilderTest::testTheParentColumnKeepsTheIntegerWidthAskedFor` |
| F40 | `toBreadcrumbs()` after `linkNodes()` left the ancestors unlinked | `CollectionEdgeCasesTest::breadcrumbsLinkTheNodesTheyFetched` |
| F41 | `Table::draw()` without a collection was a fatal error | `TableEdgeCasesTest::aTableWithoutACollectionIsEmpty` |
| F42 | A `creating` listener that called the insert off, or threw, left a hole in the numbering | E01, E04 |
| F43 | A `deleting` listener that called the delete off found the children lifted out of the node | E03, E15 |
| F44 | `deleteWithChildren()` deleted the nodes that follow, when a listener had deleted the children first | E05 |
| F45 | A listener that wrote to the tree during an insert, a move or a delete left colliding bounds or a hole | E06, E07, E08, E17, `PromotionHeardTest::aNodeTheListenerHasMovedLeavesTheTreeItIsIn`, `EarlyListenerTest::aNodeTheListenerHasMovedChangesPlacesWithItsSibling`, `EarlyListenerTest::aForcedSaveLeavesANodeWhereTheListenerHasPutIt` |
| F46 | `saveOrIgnore()` left a hole when the row was ignored | E09 |
| F47 | `Table::draw()` ignored what `setOutput()` had set and printed nothing | T09 |
| F48 | A parent or a tree chosen by a listener was written, and the node went somewhere else | E14, E18 |
| F49 | `increment()` after a move that was refused changed the bounds and not `parent_id` | E16, `CounterTest::aCounterDoesNotCarryOutAReorderThatWasCalledOff` |
| F50 | `forceSave()` through an object out of date wrote its old parent back | `StaleNodeTest::aForcedSaveDoesNotWriteAnOldParentBack` |
| F51 | `fixSubTree()` through an object out of date broke a sound tree | `RepairTest::aSoundTreeIsLeftAloneByAnObjectOutOfDate` |
| F52 | `HealthyChecker` called a tree sound whose nodes lay astride one another, inside a node that is not their parent, or a level too deep all together | H13 |
| F53 | `removeDescendants()` gave nodes that were in the trash already a new date | R18 |
| F54 | After a refused `forceDelete()` the next plain `delete()` of the object took the row for good | R19, `TrashedTreeIdTest::aRootThatCouldNotBePurgedCanStillBeTrashed` |
| F55 | The repair laid the tree on top of a leaf that a global scope hid | `GlobalScopeTest::aTreeWithAHiddenLeafIsNotRepaired` |
| F56 | `fixTree($root)` with a root read without its tree column numbered every tree as one | `RepairTest::aRootReadWithoutItsTreeRepairsItsTreeAlone` |
| F57 | `makeGap()` called on the class shifted every tree in the table | `MakeGapTest::aGapInNoTreeInParticularIsRefused` |
| F58 | A listener called ahead of the package's found the tree half done: what it wrote collided with the rest of a move or a delete, and a branch it saved on its way out was refused. One that answered with a value kept the package from its work | `EarlyListenerTest::aNodeAddedAheadOfTheMoveIsReckonedWith`, `EarlyListenerTest::aBranchSavedAheadOfItsDeleteGoesAsAWhole`, `EarlyListenerTest::nodesAddedAheadOfTheGapBeingClosedAreReckonedWith`, `EarlyListenerTest::aListenerThatAnswersDoesNotKeepThePackageFromItsWork`, `EarlyListenerTest::aListenerThatAnswersDoesNotLetARootGoFromAboveItsChildren` |
| F59 | A model that adds a condition to its update or delete, such as an optimistic lock, and finds no row: the bounds were changed as if it had, and the nodes collided | `ModelOverridesTest::aConditionOnTheUpdateDecidesOnTheMoveAsWell`, `ModelOverridesTest::aConditionOnTheDeleteLeavesTheBranchAlone`, `OptimisticLockTest::aRowThatSomebodyElseHasChangedKeepsItsPlace` |
| F60 | A node the database refused left a hole in the numbering. `createOrFirst()` takes the refusal for an answer, so nobody saw an error | `RefusedByTheDatabaseTest::createOrFirstThatFindsTheNodeLeavesNoRoom`, `RefusedByTheDatabaseTest::aRefusedNodeLeavesNoRoom` |
| F61 | A delete the database refused, for a foreign key that points at the node, left its children lifted to its parent | `RefusedByTheDatabaseTest::aRefusedDeleteLeavesTheChildrenWhereTheyWere` |
| F62 | A write lost what was changed on its target and not saved yet | `UnsavedEditsTest::theTargetKeepsWhatIsStillToBeSaved` |
| F63 | A collection linked once stayed as it was: nodes added later were missing from the tree, and a call that asks for the parents set none | `CollectionEdgeCasesTest::nodesThatCameOrWentAreLinkedAnew`, `CollectionEdgeCasesTest::parentsAreLinkedWhenTheyAreAskedForLater` |
| F64 | A new tree could be given the id of one that a global scope hides, a tenant's for one, and the two became one tree | `GlobalScopeTest::aNewTreeTakesNoIdOfAHiddenOne` |
| F65 | The checks and the repair failed with an SQL error on a model with a scope that orders or with `$withCount`, and on a connection with a table prefix | `DecoratedModelTest::aHealthyTreeIsToldFromABrokenOne` |
| F66 | An existence query inside another, `has('children.descendants')`, failed with an SQL error | Q22 |
| F67 | `parentsByModelId()` took no further condition: every column was ambiguous | Q23 |
| F68 | `lazyById()` and `chunkById()` over a branch skipped nodes and repeated others | Q24 |
| F69 | A delete that failed after the row was gone was skipped when the transaction was run again | `SecondAttemptTest::aNodeIsDeletedAndItsChildrenStay` |
| F70 | `Model::automaticallyEagerLoadRelationships()` had no effect on nodes | Q25 |
| F71 | With a read replica, two trees in a row got one id, and a node was refused a parent that had just been created | `ReadReplicaTest::aWriteDoesNotRestOnTheReplica`, `ReadReplicaTest::aTakenTreeIsTakenWhateverTheReplicaSays` |
| F72 | `Table::fromModel()` printed nothing for any node but a root | T10 |
| F73 | The migration failed on a table in a schema of its own | `MigratedTableTest::aTableInASchemaOfItsOwnGetsItsIndexes` |
| F74 | An integer key next to a public UUID got a UUID parent column | `MigratedTableTest::theParentIsOfTheTypeOfTheKeyRatherThanOfAnotherId` |
| F75 | An unsaved target raised the base exception instead of the documented `UnsavedNodeException` | C11 |
| F76 | A string key was taken for an integer when Laravel learned of it after the package: `HasUuids` in the same class, the `Table` attribute | `MigratedTableTest::theTypeOfTheKeyIsKnownInTime` |
| F77 | A new root was given the id of a tree that a listener had started meanwhile, and the two became one tree | `PromotionHeardTest::aTreeStartedMeanwhileKeepsItsId`, `PromotionHeardTest::soDoesOneStartedWhileARootIsInserted`, `PromotionHeardTest::aTreeAskedForByItsIdIsRefusedOnceItIsTaken` |
| F78 | A model that raises a version of its row with `increment()` in `performUpdate()` broke the bounds with the second move | `OwnStatementsTest::aVersionRaisedWithACounterGoesAlongWithTheMove` |
| F79 | A node that became a root kept the parent a listener ahead of the package's had given it | `ListenerCombinationsTest::aParentGivenAheadOfThePackageDoesNotStayWithARoot` |
| F80 | With a `saving` listener ahead of the package's that answers with a value, a new `parent_id` was written and the node stayed where it was | `EarlyListenerTest::anAnswerToSavingDoesNotKeepANodeFromFollowingItsParentColumn` |

To see them fail, run the tests against the sources of that release:

```shell
mkdir -p /tmp/laravel-trees-7.0.0
git archive v7.0.0 src | tar -x -C /tmp/laravel-trees-7.0.0

docker compose run --rm --build -e OWN_DEPRECATIONS=allow \
    -v /tmp/laravel-trees-7.0.0/src:/app/src:ro app \
    vendor/bin/phpunit --no-coverage --group fixes
docker compose down --volumes
```

Every one of them fails there, though not with each of its data sets. Without the `-v` line they run
on the sources at hand, and every one passes. `PHP_VERSION=8.6` in front of `docker compose run`
does it on PHP 8.6.

## Related

- [Every use case, one by one](./use-cases/README.md) — with code
- [Use Cases](./UseCases.md) — whole scenarios from start to finish
- [API Reference](./ApiReference.md) — every method on one page
- [Limitations](./Limitations.md) — what the package does not do for you
