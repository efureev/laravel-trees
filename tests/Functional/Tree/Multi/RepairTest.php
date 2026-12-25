<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Healthy\RootCheck;
use Fureev\Trees\Healthy\WrongParentCheck;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\FixableMultiCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Repair of several trees in one table. The model brings the repair along on a builder of its own,
 * as one had to before it became part of the package's, so these tests can be run against 7.0.0 and
 * fail there on what they are about. The ordinary models are the subject of the use cases.
 *
 * What to repair was picked by the bounds of the root — the very numbers being repaired — so a
 * node knocked out of that range was left as it was.
 */
class RepairTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<FixableMultiCategory>
     */
    protected static function modelClass(): string
    {
        return FixableMultiCategory::class;
    }

    /**
     * @param array<string, int|null> $values
     */
    private function corrupt(string $title, array $values): void
    {
        FixableMultiCategory::query()->where('title', $title)->toBase()->update($values);
    }

    /**
     * Two trees of root -> mid -> leaf.
     *
     * @return array<string, string>
     */
    private function twoTrees(): array
    {
        foreach (['one', 'two'] as $name) {
            $this->node("leaf $name", $this->node("mid $name", $this->node("root $name")));
        }

        return $this->shape();
    }

    #[Test]
    #[Group('F29')]
    #[Group('fixes')]
    public function aNodeOutsideTheRangeOfItsRootIsRepaired(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('leaf one', ['lft' => 40, 'rgt' => 41]);

        $changed = FixableMultiCategory::fixMultiTree();

        static::assertSame($healthy, $this->shape());
        static::assertSame([1 => 1, 2 => 0], $changed);
    }

    #[Test]
    #[Group('F29')]
    #[Group('fixes')]
    public function aRootWithDamagedBoundsIsRepaired(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('root one', ['lft' => 9, 'rgt' => 3, 'lvl' => 4]);

        FixableMultiCategory::fixMultiTree();

        static::assertSame($healthy, $this->shape());
    }

    #[Test]
    public function oneTreeIsRepairedFromItsRoot(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('leaf one', ['lft' => 40, 'rgt' => 41]);
        $this->corrupt('leaf two', ['lft' => 40, 'rgt' => 41]);

        $root = FixableMultiCategory::query()->where('title', 'root one')->first();
        FixableMultiCategory::fixTree($root);

        static::assertSame($healthy['leaf one'], $this->shape()['leaf one']);
        static::assertSame('t2 40-41 L2 mid two', $this->shape()['leaf two']);
    }

    #[Test]
    public function theRootHandedOverAgreesWithItsRow(): void
    {
        $this->twoTrees();
        $this->corrupt('root one', ['rgt' => 30]);

        $root = FixableMultiCategory::query()->where('title', 'root one')->first();
        static::assertSame(30, $root->rightValue());

        FixableMultiCategory::fixTree($root);

        static::assertSame(6, $root->rightValue());
        static::assertFalse($root->isDirty());
    }

    /**
     * There is no root to find it by, which is how it used to be skipped.
     */
    #[Test]
    #[Group('F29')]
    #[Group('fixes')]
    public function aTreeWithoutARootIsRepaired(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('root one', ['parent_id' => 999]);

        FixableMultiCategory::fixMultiTree();

        static::assertSame($healthy, $this->shape());
        $this->assertHealthy();
    }

    /**
     * Only the link that is broken is replaced. The nodes below the orphan have a parent, and it
     * is there.
     */
    #[Test]
    #[Group('F31')]
    #[Group('fixes')]
    public function anOrphanedBranchKeepsItsShape(): void
    {
        $root = $this->node('root');
        $mid  = $this->node('mid', $this->node('top', $root));
        $this->node('leaf', $mid);
        $this->corrupt('mid', ['parent_id' => 999]);

        FixableMultiCategory::fixMultiTree();

        static::assertSame(
            [
                'root' => 't1 1-8 L0 -',
                'top'  => 't1 2-3 L1 root',
                'mid'  => 't1 4-7 L1 root',
                'leaf' => 't1 5-6 L2 mid',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * It hangs from the node the repair was asked for, next to the children that are there.
     */
    #[Test]
    #[Group('F31')]
    #[Group('fixes')]
    public function anOrphanInABranchIsHungFromTheTopOfTheBranch(): void
    {
        $root   = $this->node('root');
        $branch = $this->node('branch', $root);
        $this->node('first', $branch);
        $this->node('leaf', $this->node('orphan', $branch));
        $this->corrupt('orphan', ['parent_id' => 999]);

        FixableMultiCategory::fixTree($branch);

        static::assertSame(
            [
                'root'   => 't1 1-10 L0 -',
                'branch' => 't1 2-9 L1 root',
                'first'  => 't1 3-4 L2 branch',
                'orphan' => 't1 5-8 L2 branch',
                'leaf'   => 't1 6-7 L3 orphan',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * `a` and `b` name each other, and `leaf` hangs from `b`. One link has to go to open the
     * cycle; the leaf is below it, not on it.
     */
    #[Test]
    #[Group('F31')]
    #[Group('fixes')]
    public function aCycleIsOpenedInOnePlace(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);
        $this->node('leaf', $b);

        $this->corrupt('a', ['parent_id' => $b->getKey()]);
        $this->corrupt('b', ['parent_id' => $a->getKey()]);

        FixableMultiCategory::fixMultiTree();

        $parents = array_map(static fn(string $row) => array_last(explode(' ', $row)), $this->shape());

        static::assertSame('b', $parents['leaf']);
        static::assertContains([$parents['a'], $parents['b']], [['root', 'a'], ['b', 'root']]);
        $this->assertHealthy();
    }

    /**
     * The one that is taken out first is the one the search begins with, unless it is only below.
     */
    #[Test]
    #[Group('F31')]
    #[Group('fixes')]
    public function aNodeBelowACycleStaysWhereItIsWhereverItComes(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);
        $this->node('leaf', $b);

        $this->corrupt('a', ['parent_id' => $b->getKey()]);
        $this->corrupt('b', ['parent_id' => $a->getKey()]);
        $this->corrupt('leaf', ['lft' => 0]);

        FixableMultiCategory::fixMultiTree();

        static::assertStringEndsWith(' b', $this->shape()['leaf']);
        $this->assertHealthy();
    }

    /**
     * Such a tree was not broken by any check: with no root among its rows, there was nothing to
     * group by the tree.
     */
    #[Test]
    #[Group('F38')]
    #[Group('fixes')]
    public function aTreeThatLostItsRootIsReported(): void
    {
        $this->node('healthy');
        $root = $this->node('root');
        $this->node('leaf', $root);
        $root->newQuery()->whereKey($root->getKey())->toBase()->delete();

        static::assertSame(1, (new RootCheck(static::modelClass()))->check());
    }

    /**
     * What `$root->setTree(42)->save()` used to leave: the root in one tree, all it holds in
     * another. The children looked like orphans there, and a repair hung them from each other.
     */
    #[Test]
    #[Group('F30')]
    #[Group('fixes')]
    public function aRootInATreeOfItsOwnGetsItsBranchBack(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('root one', ['tree_id' => 42]);

        $changed = FixableMultiCategory::fixMultiTree();

        static::assertSame(str_replace('t1 ', 't42 ', $healthy), $this->shape());
        static::assertSame([2, 42], array_keys($changed));
        static::assertSame(2, $changed[42]);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F30')]
    #[Group('fixes')]
    public function repairingOneTreeRepairsTheOnesItsNodesAreScatteredOver(): void
    {
        $healthy = $this->twoTrees();
        $this->corrupt('mid one', ['tree_id' => 2]);
        $this->corrupt('leaf two', ['tree_id' => 7]);

        FixableMultiCategory::fixTree(FixableMultiCategory::query()->where('title', 'root one')->first());

        static::assertSame($healthy, $this->shape());
        $this->assertHealthy();
    }

    /**
     * Links in a circle, across trees: there is no top to take the tree from, and any of them
     * will do as long as it is one.
     */
    #[Test]
    #[Group('F30')]
    #[Group('fixes')]
    public function aCycleAcrossTreesEndsUpInOneOfThem(): void
    {
        $this->twoTrees();
        $keys = FixableMultiCategory::query()->pluck('id', 'title');
        $this->corrupt('mid one', ['parent_id' => $keys['mid two']]);
        $this->corrupt('mid two', ['parent_id' => $keys['mid one']]);

        FixableMultiCategory::fixMultiTree();

        $this->assertHealthy();
        static::assertCount(6, $this->shape());
        static::assertStringEndsWith('mid one', $this->shape()['leaf one']);
        static::assertStringEndsWith('mid two', $this->shape()['leaf two']);
    }

    #[Test]
    #[Group('F28')]
    #[Group('fixes')]
    public function withoutARootEveryTreeIsRepaired(): void
    {
        $healthy = $this->twoTrees();
        static::assertSame(0, FixableMultiCategory::fixTree());
        static::assertSame($healthy, $this->shape());

        $this->corrupt('leaf one', ['lft' => 40, 'rgt' => 41]);
        $this->corrupt('leaf two', ['lft' => 40, 'rgt' => 41]);

        static::assertSame(2, FixableMultiCategory::fixTree());
        static::assertSame($healthy, $this->shape());
    }

    #[Test]
    public function rowsWithoutATreeAreLeftOutOfTheRepair(): void
    {
        $healthy = $this->twoTrees();
        FixableMultiCategory::query()->getConnection()->statement(
            'alter table categories_multi alter tree_id drop not null'
        );
        FixableMultiCategory::query()->toBase()->insert(['title' => 'loose', 'lft' => 1, 'rgt' => 2, 'lvl' => 0]);

        FixableMultiCategory::fixMultiTree();

        static::assertSame($healthy, array_diff_key($this->shape(), ['loose' => true]));
    }

    /**
     * `mid` claims room that belongs to its sibling. The sibling is inside of it by the bounds
     * and has a parent elsewhere, so there is more to repair than the branch.
     */
    #[Test]
    #[Group('F32')]
    #[Group('fixes')]
    public function aBranchThatOverlapsItsSiblingDoesNotSwallowIt(): void
    {
        $root = $this->node('root');
        $mid  = $this->node('mid', $root);
        $this->node('leaf', $mid);
        $this->node('sibling', $root);
        $healthy = $this->shape();
        $this->corrupt('mid', ['rgt' => 9]);

        FixableMultiCategory::query()->fixSubTree($this->fresh($mid));

        static::assertSame($healthy, $this->shape());
        $this->assertHealthy();
    }

    /**
     * A root says which tree to repair, and it need not have been read with that column.
     */
    #[Test]
    #[Group('F56')]
    #[Group('fixes')]
    public function aRootReadWithoutItsTreeRepairsItsTreeAlone(): void
    {
        $healthy = $this->twoTrees();
        $root    = FixableMultiCategory::query()
            ->select(['id', 'lft', 'rgt', 'lvl', 'parent_id'])
            ->where('title', 'root one')
            ->firstOrFail();

        static::assertSame(0, FixableMultiCategory::fixTree($root));
        static::assertSame($healthy, $this->shape());
        static::assertSame(1, $root->treeValue());
    }

    #[Test]
    public function aRootThatIsInNoTreeLeavesTheTreesAlone(): void
    {
        $healthy = $this->twoTrees();
        FixableMultiCategory::query()->getConnection()->statement(
            'alter table categories_multi alter tree_id drop not null'
        );
        FixableMultiCategory::query()->toBase()->insert(['title' => 'loose', 'lft' => 5, 'rgt' => 9, 'lvl' => 3]);

        FixableMultiCategory::fixTree(FixableMultiCategory::query()->where('title', 'loose')->firstOrFail());

        static::assertSame($healthy, array_diff_key($this->shape(), ['loose' => true]));
    }

    /**
     * The tree column alone is wrong, and the check that is about parents says so.
     */
    #[Test]
    public function aNodeInAnotherTreeThanItsParentIsCounted(): void
    {
        $this->twoTrees();
        $this->corrupt('leaf one', ['tree_id' => 7]);

        static::assertSame(1, (new WrongParentCheck(FixableMultiCategory::class))->check());

        // Each fits into the other tree as well as into its own.
        $this->corrupt('leaf one', ['tree_id' => 2]);
        $this->corrupt('leaf two', ['tree_id' => 1]);

        static::assertSame(2, (new WrongParentCheck(FixableMultiCategory::class))->check());
    }

    /**
     * The keys go down the branch in the wrong order, so the way up is walked in full.
     */
    #[Test]
    public function aDeepBranchFiledUnderAnotherTreeFollowsItsParent(): void
    {
        $this->twoTrees();
        $leaf = FixableMultiCategory::query()->where('title', 'leaf two')->value('id');

        foreach (range(1, 5) as $i) {
            FixableMultiCategory::query()->toBase()->insert(
                [
                    'id'        => (100 + $i),
                    'title'     => "n$i",
                    'lft'       => (10 * $i),
                    'rgt'       => (10 * $i + 1),
                    'lvl'       => 1,
                    'parent_id' => ($i === 5) ? $leaf : (101 + $i),
                    'tree_id'   => 1,
                ]
            );
        }

        FixableMultiCategory::fixMultiTree();

        $this->assertHealthy();
        static::assertStringStartsWith('t2 ', $this->shape()['n1']);
        static::assertStringEndsWith(' L7 n2', $this->shape()['n1']);
    }

    /**
     * A node with no tree id goes where its parent is. A parent with none leaves its child alone.
     */
    #[Test]
    public function aNodeWithoutATreeIsTakenIntoTheOneOfItsParent(): void
    {
        $healthy = $this->twoTrees();
        FixableMultiCategory::query()->getConnection()->statement(
            'alter table categories_multi alter tree_id drop not null'
        );

        $this->corrupt('leaf one', ['tree_id' => null]);
        FixableMultiCategory::fixMultiTree();
        static::assertSame($healthy, $this->shape());

        // The other tree has something to correct, so that the parents are walked at all.
        $this->corrupt('root one', ['tree_id' => null]);
        $this->corrupt('leaf two', ['tree_id' => 1]);

        try {
            FixableMultiCategory::fixMultiTree();
            static::fail('The parent of the node is in no tree.');
        } catch (Exception) {
        }

        static::assertSame(
            1,
            FixableMultiCategory::query()->where('title', 'mid one')->firstOrFail()->treeValue()
        );
    }

    /**
     * Below a cycle, not on it: the walk up has to notice that it goes round.
     */
    #[Test]
    #[Group('F30')]
    #[Group('fixes')]
    public function aBranchBelowACycleAcrossTreesIsRepaired(): void
    {
        $this->twoTrees();
        $this->node('deep', FixableMultiCategory::query()->where('title', 'leaf two')->firstOrFail());
        $keys = FixableMultiCategory::query()->pluck('id', 'title');
        $this->corrupt('mid one', ['parent_id' => $keys['leaf two']]);
        $this->corrupt('mid two', ['parent_id' => $keys['mid one']]);

        FixableMultiCategory::fixMultiTree();

        $this->assertHealthy();
        static::assertCount(7, $this->shape());
        static::assertStringEndsWith('leaf two', $this->shape()['deep']);
    }

    /**
     * The branch was picked and numbered by the bounds of the object in hand, so the repair broke a
     * tree that was sound.
     */
    #[Test]
    #[Group('F51')]
    #[Group('fixes')]
    public function aSoundTreeIsLeftAloneByAnObjectOutOfDate(): void
    {
        $this->twoTrees();
        $stale = FixableMultiCategory::query()->where('title', 'mid one')->firstOrFail();

        $first = static::model(['title' => 'first']);
        $first->insertBefore($this->fresh($stale))->save();
        $this->node('nested', $first);
        $healthy = $this->shape();

        static::assertSame(0, FixableMultiCategory::query()->fixSubTree($stale));
        static::assertSame($healthy, $this->shape());
    }
}
