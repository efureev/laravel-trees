<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\QueryBuilderV2;
use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

trait Reading
{
    private const string LIBRARY = 'root(a(a1 a2) b(b1(b11)) c)';

    #[Test]
    #[Group('Q01')]
    public function theWayUpToTheRootIsRead(): void
    {
        $this->plant(self::LIBRARY);
        $node = $this->node('b11');

        static::assertSame('b1', $node->parent?->title);
        static::assertSame(['root', 'b', 'b1'], $this->titles($node->ancestors));
        static::assertSame(['root', 'b', 'b1'], $this->titles($node->ancestors()->get()));
        static::assertSame(['root', 'b', 'b1'], $this->titles($node->parents()));
        static::assertSame(['b', 'b1'], $this->titles($node->parents(1)));
        static::assertSame(['root', 'b', 'b1'], $this->titles($node->parentsBuilder()->get()));
        static::assertSame('b', $node->parentByLevel(1)?->title);
        static::assertSame('root', $node->getRoot()?->title);

        static::assertNull($this->node('root')->parent);
        static::assertSame([], $this->titles($this->node('root')->ancestors));
    }

    #[Test]
    #[Group('Q02')]
    public function theWayUpIsReadByAKeyAlone(): void
    {
        $this->plant(self::LIBRARY);
        $key   = $this->node('b11')->getKey();
        $query = static fn() => static::model()->newQuery();

        static::assertSame(['root', 'b', 'b1'], $this->titles($query()->parentsByModelId($key)->get()));
        static::assertSame(['b', 'b1'], $this->titles($query()->parentsByModelId($key, 1)->get()));
        static::assertSame(
            [
                'root',
                'b',
                'b1',
                'b11',
            ],
            $this->titles($query()->parentsByModelId($key, andSelf: true)->get())
        );
        static::assertSame([], $this->titles($query()->parentsByModelId($this->absentKey())->get()));
    }

    #[Test]
    #[Group('Q03')]
    public function theBranchBelowIsRead(): void
    {
        $this->plant(self::LIBRARY);
        $root = $this->node('root');

        static::assertSame(['a', 'b', 'c'], $this->titles($root->children));
        static::assertSame(['a', 'a1', 'a2', 'b', 'b1', 'b11', 'c'], $this->titles($root->descendants));
        static::assertSame(7, $root->descendants()->count());
        static::assertSame(['b1', 'b11'], $this->titles($this->node('b')->descendants()->get()));
        static::assertSame([], $this->titles($this->node('c')->descendants));
        static::assertSame([], $this->titles($this->node('c')->children));
    }

    #[Test]
    #[Group('Q04')]
    public function theBranchBelowIsReadToADepth(): void
    {
        $this->plant(self::LIBRARY);
        $query = fn() => $this->node('root')->newNestedSetQuery();

        static::assertSame(['a', 'b', 'c'], $this->titles($query()->descendantsQuery(1)->get()));
        static::assertSame(['a', 'a1', 'a2', 'b', 'b1', 'c'], $this->titles($query()->descendantsQuery(2)->get()));
        static::assertSame(['root', 'a', 'b', 'c'], $this->titles($query()->descendantsQuery(1, true)->get()));
        static::assertSame(['c', 'b', 'a'], $this->titles($query()->descendantsQuery(1, false, true)->get()));
    }

    #[Test]
    #[Group('Q05')]
    public function theSiblingsAreRead(): void
    {
        $this->plant(self::LIBRARY);
        $node = $this->node('b');

        static::assertSame(['a', 'c'], $this->titles($node->siblings()->defaultOrder()->get()));
        static::assertSame(['a', 'b', 'c'], $this->titles($node->siblingsAndSelf()->defaultOrder()->get()));
        static::assertSame('a', $node->prevSibling()->first()?->title);
        static::assertSame('c', $node->nextSibling()->first()?->title);
        static::assertSame(['a'], $this->titles($node->prevSiblings()->get()));
        static::assertSame(['c'], $this->titles($node->nextSiblings()->get()));
        static::assertNull($this->node('a')->prevSibling()->first());
        static::assertNull($this->node('c')->nextSibling()->first());
        static::assertSame([], $this->titles($this->node('b1')->siblings()->get()));
    }

    #[Test]
    #[Group('Q06')]
    public function thereIsNothingBesideARootInItsTree(): void
    {
        $this->plant(self::LIBRARY);
        $root = $this->node('root');

        static::assertSame([], $this->titles($root->prevSiblings()->get()));
        static::assertSame([], $this->titles($root->nextSiblings()->get()));
        static::assertNull($root->prevSibling()->first());
        static::assertNull($root->nextSibling()->first());
    }

    #[Test]
    #[Group('Q07')]
    public function theTreeIsWalkedByPosition(): void
    {
        $this->plant(self::LIBRARY);
        $node = $this->node('b');

        static::assertSame('a', $node->prev()->first()?->title);
        static::assertSame('c', $node->next()->first()?->title);
        static::assertSame(
            [
                'root',
                'a',
                'a1',
                'a2',
            ],
            $this->titles($node->prevNodes()->defaultOrder()->get())
        );
        static::assertSame(['b1', 'b11', 'c'], $this->titles($node->nextNodes()->defaultOrder()->get()));
    }

    #[Test]
    #[Group('Q08')]
    public function theLeavesAreRead(): void
    {
        $this->plant(self::LIBRARY);
        $query = fn(string $title) => $this->node($title)->newNestedSetQuery();

        static::assertSame(['a1', 'a2', 'b11', 'c'], $this->titles($query('root')->leaves()->get()));
        static::assertSame(['c'], $this->titles($query('root')->leaves(1)->get()));
        static::assertSame(['b11'], $this->titles($query('b')->leaves()->get()));
        static::assertSame(['a1', 'a2', 'b11', 'c'], $this->titles($query('root')->leaf()->defaultOrder()->get()));
    }

    #[Test]
    #[Group('Q09')]
    public function oneSliceOfTheTreeIsRead(): void
    {
        $this->plant(self::LIBRARY);
        $root  = $this->node('root');
        $query = static fn() => $root->isMulti()
            ? $root->newQuery()->byTree($root->treeValue())->defaultOrder()
            : $root->newQuery()->defaultOrder();

        static::assertSame(['root'], $this->titles($query()->root()->get()));
        static::assertSame(['a', 'a1', 'a2', 'b', 'b1', 'b11', 'c'], $this->titles($query()->notRoot()->get()));
        static::assertSame(['a1', 'a2', 'b1'], $this->titles($query()->byLevel(2)->get()));
        static::assertSame(['root', 'a', 'b', 'c'], $this->titles($query()->toLevel(1)->get()));
        static::assertSame(['a1', 'a2'], $this->titles($query()->byParent($this->node('a'))->get()));
        static::assertSame(['a1', 'a2'], $this->titles($query()->byParent($this->node('a')->getKey())->get()));
    }

    #[Test]
    #[Group('Q10')]
    public function aConditionOnTheBranchIsPartOfAQuery(): void
    {
        $this->plant(self::LIBRARY);
        $query = static fn() => static::model()->newQuery();

        static::assertSame(
            [
                'b1',
                'b11',
            ],
            $this->titles($query()->whereDescendantOf($this->node('b'))->defaultOrder()->get())
        );
        static::assertSame(
            [
                'b1',
                'b11',
            ],
            $this->titles($query()->whereDescendantOf($this->node('b')->getKey())->defaultOrder()->get())
        );
        static::assertSame(
            [
                'b',
                'b1',
                'b11',
            ],
            $this->titles($query()->whereDescendantOf($this->node('b'), andSelf: true)->defaultOrder()->get())
        );
        static::assertSame(['root', 'b', 'b1'], $this->titles($query()->whereAncestorOf($this->node('b11'))->get()));
        static::assertSame(
            [
                'root',
                'b',
                'c',
            ],
            $this->titles($query()->where('title', 'c')->whereAncestorOf($this->node('b1'), 'or')->get())
        );
    }

    #[Test]
    #[Group('Q11')]
    public function nodesAreFilteredByWhatTheyHave(): void
    {
        $this->plant(self::LIBRARY);
        $mine  = Forest::parse(self::LIBRARY)->titles();
        $query = static fn() => static::model()->newQuery()->whereIn('title', $mine)->defaultOrder();

        static::assertSame(['root', 'a', 'b', 'b1'], $this->titles($query()->has('descendants')->get()));
        static::assertSame(['a1', 'a2', 'b11', 'c'], $this->titles($query()->doesntHave('descendants')->get()));
        static::assertSame(['root'], $this->titles($query()->doesntHave('ancestors')->get()));
        static::assertSame(['root', 'a'], $this->titles($query()->has('children', '>', 1)->get()));
        static::assertSame(
            [
                'root',
                'b',
                'b1',
            ],
            $this->titles($query()->whereHas('descendants', static fn($q) => $q->where('title', 'b11'))->get())
        );

        $counts = $query()
            ->withCount(['descendants', 'ancestors', 'children'])
            ->get()
            ->mapWithKeys(
                static fn(AbstractModel $node) => [
                    $node->title => implode(
                        ' ',
                        $node->only(['descendants_count', 'ancestors_count', 'children_count'])
                    ),
                ]
            );

        static::assertSame('7 0 3', $counts['root']);
        static::assertSame('1 2 1', $counts['b1']);
        static::assertSame('0 3 0', $counts['b11']);
    }

    #[Test]
    #[Group('Q12')]
    public function relationsAreLoadedForManyNodesAtOnce(): void
    {
        $this->plant(self::LIBRARY);
        $connection = static::model()->getConnection();

        $connection->flushQueryLog();
        $nodes = static::model()->newQuery()
            ->with(['descendants', 'ancestors', 'children', 'parent'])
            ->get()
            ->keyBy('title');

        static::assertCount(5, $connection->getQueryLog());
        static::assertSame(['b1', 'b11'], $this->titles($nodes['b']->descendants));
        static::assertSame(['root', 'b', 'b1'], $this->titles($nodes['b11']->ancestors));
        static::assertSame(['a', 'b', 'c'], $this->titles($nodes['root']->children));
        static::assertSame('a', $nodes['a2']->parent?->title);
        static::assertCount(5, $connection->getQueryLog(), 'Nothing is asked twice.');
    }

    #[Test]
    #[Group('Q13')]
    public function theOrderOfTheTreeIsReplacedOnRequest(): void
    {
        $this->plant('root(c a b)');
        $root = $this->node('root');

        static::assertSame(['c', 'a', 'b'], $this->titles($root->children()->get()));
        static::assertSame(['c', 'a', 'b'], $this->titles($root->children()->orderBy('title')->get()));
        static::assertSame(['a', 'b', 'c'], $this->titles($root->children()->reorder('title')->get()));
        static::assertSame(
            [
                'b',
                'a',
                'c',
                'root',
            ],
            $this->titles($root->newNestedSetQuery()->treeCondition()->defaultOrder(SORT_DESC)->get())
        );
    }

    #[Test]
    #[Group('Q14')]
    public function aNodeAnswersAboutItself(): void
    {
        $this->plant(self::LIBRARY);
        [
            $root,
            $b,
            $b1,
            $b11,
            $c,
        ] = array_map($this->node(...), ['root', 'b', 'b1', 'b11', 'c']);

        static::assertTrue($root->isRoot());
        static::assertFalse($b->isRoot());
        static::assertTrue($c->isLeaf());
        static::assertFalse($b->isLeaf());
        static::assertTrue($b1->isLevel(2));
        static::assertTrue($b11->isChildOf($b));
        static::assertTrue($b11->isDescendantOf($root));
        static::assertFalse($b11->isDescendantOf($c));
        static::assertTrue($b11->isDirectChildOf($b1));
        static::assertFalse($b11->isDirectChildOf($b));
        static::assertTrue($b->isEqualTo($this->node('b')));
        static::assertFalse($b->isEqualTo($c));
        static::assertSame([1, 16, 0, null], array_slice($root->getBounds(), 0, 4));
    }

    #[Test]
    #[Group('Q15')]
    #[Group('refused')]
    public function theBoundsOfANodeThatIsNotThereAreRefused(): void
    {
        $this->plant(self::LIBRARY);

        $this->assertRefused(
            ModelNotFoundException::class,
            fn() => static::model()->newQuery()->whereDescendantOf($this->absentKey())->get()
        );
    }

    /**
     * Whatever the columns are called, an accessor names them and reads them.
     */
    #[Test]
    #[Group('Q16')]
    public function thePositionIsReadByName(): void
    {
        $this->plant(self::LIBRARY);
        $node = $this->node('b1');
        $row  = static fn(string $column) => $node->getRawOriginal($column);

        static::assertSame([9, 12, 2], [$node->leftValue(), $node->rightValue(), $node->levelValue()]);
        static::assertSame($this->node('b')->getKey(), $node->parentValue());
        static::assertSame($node->leftValue(), $row((string)$node->leftAttribute()));
        static::assertSame($node->rightValue(), $row((string)$node->rightAttribute()));
        static::assertSame($node->levelValue(), $row((string)$node->levelAttribute()));
        static::assertSame($node->parentValue(), $row((string)$node->parentAttribute()));
        static::assertSame($node->isMulti(), $node->treeAttribute() !== null);
        static::assertSame($node->isMulti(), $node->treeValue() !== null);
        static::assertSame($node->getTreeConfig()->columnsNames(), $node->getTreeBuilder()->columnsNames());
    }

    #[Test]
    #[Group('Q22')]
    #[Group('F66')]
    #[Group('fixes')]
    public function nodesAreFilteredByWhatTheirRelativesHave(): void
    {
        $this->plant(self::LIBRARY);
        $mine = Forest::parse(self::LIBRARY)->titles();
        $with = fn(string $relation) => $this->titles(
            static::model()->newQuery()->whereIn('title', $mine)->has($relation)->defaultOrder()->get()
        );

        static::assertSame(['root', 'b'], $with('descendants.descendants'));
        static::assertSame(['root', 'b'], $with('children.descendants'));
        static::assertSame(['root', 'b'], $with('children.children'));
        static::assertSame(['a1', 'a2', 'b1', 'b11'], $with('parent.ancestors'));
        static::assertSame(['b11'], $with('ancestors.ancestors.ancestors'));
    }

    #[Test]
    #[Group('Q23')]
    #[Group('F67')]
    #[Group('fixes')]
    public function theWayUpFromAKeyTakesMoreConditions(): void
    {
        $this->plant(self::LIBRARY);
        $above = fn() => static::model()->newQuery()->parentsByModelId($this->node('b11')->getKey());

        static::assertSame(['b'], $this->titles($above()->where('title', 'b')->get()));
        static::assertSame(['b1'], $this->titles($above()->byLevel(2)->get()));
        static::assertSame(['b', 'b1'], $this->titles($above()->notRoot()->get()));
        static::assertSame(['b1', 'b', 'root'], $this->titles($above()->defaultOrder(SORT_DESC)->get()));
        static::assertSame(3, $above()->count());
    }

    /**
     * What goes by the key has to be in the order of the keys, or a page starts where another ends.
     */
    #[Test]
    #[Group('Q24')]
    #[Group('F68')]
    #[Group('fixes')]
    public function aBranchIsReadPageByPage(): void
    {
        $this->plant(self::LIBRARY);
        $this->node('c')->appendTo($this->node('a'))->save();
        $this->node('b1')->prependTo($this->node('root'))->save();

        $root  = $this->node('root');
        $below = array_values(array_diff(Forest::parse(self::LIBRARY)->titles(), ['root']));
        $key   = $root->getKeyName();

        foreach ([1, 2, 3, 100] as $size) {
            static::assertEqualsCanonicalizing(
                $below,
                $root->descendants()->lazyById($size, $key)->pluck('title')->all(),
                "by $size"
            );
            static::assertEqualsCanonicalizing(
                $below,
                $root->descendants()->lazyByIdDesc($size, $key)->pluck('title')->all(),
                "by $size, backwards"
            );
        }

        $seen = [];
        $root->children()->chunkById(
            2,
            static function ($nodes) use (&$seen) {
                array_push($seen, ...$nodes->pluck('title')->all());
            },
            $key
        );
        static::assertEqualsCanonicalizing(['a', 'b', 'b1'], $seen);

        // The two that do it, on their own: another order of the caller's stays.
        $query  = static fn() => static::model()->newQuery()->defaultOrder()->orderBy('title');
        $orders = static fn(QueryBuilderV2 $query) => array_column($query->getQuery()->orders, 'direction', 'column');

        static::assertSame(
            [
                'title' => 'asc',
                $key    => 'asc',
            ],
            $orders($query()->forPageAfterId(2, null, $key))
        );
        static::assertSame(
            [
                'title' => 'asc',
                $key    => 'desc',
            ],
            $orders($query()->forPageBeforeId(2, null, $key))
        );

        $left = (string)$root->leftAttribute();
        static::assertSame(
            [$key => 'asc'],
            $orders(static::model()->newQuery()->orderBy($left)->forPageAfterId(2, null, $key))
        );
    }

    /**
     * `Model::automaticallyEagerLoadRelationships()`, which Laravel hands to a collection of its own.
     */
    #[Test]
    #[Group('Q25')]
    #[Group('F70')]
    #[Group('fixes')]
    public function relationsLoadThemselvesForAllAtOnce(): void
    {
        $this->plant(self::LIBRARY);
        $connection = static::model()->getConnection();
        $count      = static function () use ($connection): int {
            $connection->flushQueryLog();
            static::model()->newQuery()->get()->each(static fn(AbstractModel $node) => $node->children->count());

            return count($connection->getQueryLog());
        };

        static::assertGreaterThan(2, $count());

        Model::automaticallyEagerLoadRelationships();

        try {
            static::assertSame(2, $count());
        } finally {
            Model::automaticallyEagerLoadRelationships(false);
        }
    }
}
