<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Healthy;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Healthy\MissingParentCheck;
use Fureev\Trees\Healthy\WrongParentCheck;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\GloballyScopedCategory;
use Fureev\Trees\Tests\models\v5\NonTreeModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Eloquent applies global scopes to a copy of the builder. The two checks that join the table to
 * itself put their join on that copy and returned the original, so on a model with any scope at
 * all they counted every row of a perfectly good tree.
 */
class GlobalScopeTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<GloballyScopedCategory>
     */
    protected static function modelClass(): string
    {
        return GloballyScopedCategory::class;
    }

    #[Test]
    #[Group('F36')]
    #[Group('fixes')]
    public function aHealthyTreeReadsAsHealthy(): void
    {
        $this->node('leaf', $this->node('mid', $this->node('root')));

        $this->assertHealthy();
        static::assertFalse((new HealthyChecker(GloballyScopedCategory::class))->isBroken());
    }

    #[Test]
    #[Group('F36')]
    #[Group('fixes')]
    public function aRealDefectIsStillFound(): void
    {
        $leaf = $this->node('leaf', $this->node('mid', $this->node('root')));

        $row = static::model()->newQuery()->whereKey($leaf->getKey())->toBase();

        $row->update(['lvl' => 7]);
        static::assertSame(1, (new WrongParentCheck(GloballyScopedCategory::class))->check());
        static::assertSame(0, (new MissingParentCheck(GloballyScopedCategory::class))->check());

        $row->update(['parent_id' => 999]);
        static::assertSame(0, (new WrongParentCheck(GloballyScopedCategory::class))->check());
        static::assertSame(1, (new MissingParentCheck(GloballyScopedCategory::class))->check());
    }

    /**
     * The next id was the one after the highest that the scope lets through.
     */
    #[Test]
    #[Group('F64')]
    #[Group('fixes')]
    public function aNewTreeTakesNoIdOfAHiddenOne(): void
    {
        $this->node('foreign');
        $this->node('mine');

        static::assertSame(
            [
                'foreign' => 't1 1-2 L0 -',
                'mine'    => 't2 1-2 L0 -',
            ],
            $this->shape()
        );
    }

    /**
     * What the scope hides is not the check's business.
     */
    #[Test]
    #[Group('F36')]
    #[Group('fixes')]
    public function rowsTheScopeHidesAreNotCounted(): void
    {
        $this->node('mid', $this->node('root'));

        static::model()->getConnection()->table('globally_scoped_categories')->insert(
            [
                'title'     => 'foreign',
                'lft'       => 9,
                'rgt'       => 3,
                'lvl'       => 5,
                'parent_id' => 999,
                'tree_id'   => 50,
            ]
        );

        $this->assertHealthy();
    }

    #[Test]
    #[TestWith([NonTreeModel::class])]
    #[TestWith(['No\Such\Model'])]
    #[Group('F37')]
    #[Group('fixes')]
    public function somethingThatIsNotANodeIsNamedAsSuch(string $class): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Model should be a Tree Node');

        new HealthyChecker($class);
    }

    /**
     * A parent the scope hides is not a parent that is gone. Taking it for one would replace a
     * link that is right.
     */
    #[Test]
    #[Group('F35')]
    #[Group('fixes')]
    public function aTreeWithAHiddenParentIsNotRepaired(): void
    {
        $foreign = $this->node('foreign', $this->node('root'));
        $this->node('leaf', $foreign);
        $before = $this->shape();

        foreach ([null, $this->fresh($foreign->parent)] as $root) {
            try {
                GloballyScopedCategory::fixTree($root);
                static::fail('The link to the hidden parent would be lost.');
            } catch (Exception $e) {
                static::assertSame(
                    "Can not repair the tree: it has nodes under #{$foreign->getKey()}, which exists, but not among " .
                    'the nodes of this tree the model can see.',
                    $e->getMessage()
                );
            }
        }

        static::assertSame($before, $this->shape());
    }

    /**
     * Nor is a child it hides. The tree was numbered without it, and laid on top of it.
     */
    #[Test]
    #[Group('F55')]
    #[Group('fixes')]
    public function aTreeWithAHiddenLeafIsNotRepaired(): void
    {
        $mid = $this->node('mid', $this->node('root'));
        $this->node('foreign', $mid);
        $this->node('leaf', $mid);
        $before = $this->shape();

        foreach ([null, $this->fresh($mid->parent), $this->fresh($mid)] as $node) {
            try {
                GloballyScopedCategory::fixTree($node);
                static::fail('The tree would be laid on top of the hidden node.');
            } catch (Exception $e) {
                static::assertSame(
                    "Can not repair the tree: under #{$mid->getKey()} it has nodes the model can not see.",
                    $e->getMessage()
                );
            }
        }

        static::assertSame($before, $this->shape());
    }

    /**
     * A parent that is gone and one that is hidden, side by side: the second still stops it.
     */
    #[Test]
    public function aHiddenParentIsToldFromOneThatIsGone(): void
    {
        $root    = $this->node('root');
        $orphan  = $this->node('orphan', $root);
        $foreign = $this->node('foreign', $root);
        $this->node('child', $foreign);

        GloballyScopedCategory::query()->toBase()->where('id', $orphan->getKey())->update(['parent_id' => 0]);
        $before = $this->shape();

        try {
            GloballyScopedCategory::fixTree();
            static::fail('The link to the hidden parent would be overwritten.');
        } catch (Exception $e) {
            static::assertStringContainsString("#{$foreign->getKey()}", $e->getMessage());
        }

        static::assertSame($before, $this->shape());
    }

    /**
     * All of them are named, for whoever has to look into it.
     */
    #[Test]
    public function everyNodeInTheWayOfARepairIsNamed(): void
    {
        $root = $this->node('root');
        $mids = array_map(fn(string $title) => $this->node($title, $root)->getKey(), ['m1', 'm2']);

        foreach ($mids as $key) {
            $this->node('foreign', GloballyScopedCategory::query()->find($key));
        }

        try {
            GloballyScopedCategory::fixTree();
            static::fail('The tree would be laid on top of the hidden nodes.');
        } catch (Exception $e) {
            static::assertStringContainsString("#$mids[0], #$mids[1]", $e->getMessage());
        }

        // The hidden ones are parents now, and what is under them can be seen.
        $hidden = static::model()->newQueryWithoutScopes()->where('title', 'foreign')->orderBy('id')->pluck('id');

        foreach ($hidden as $key) {
            $this->node("under $key", static::model()->newQueryWithoutScopes()->find($key));
        }

        try {
            GloballyScopedCategory::fixTree();
            static::fail('The links to the hidden parents would be lost.');
        } catch (Exception $e) {
            static::assertStringContainsString("#$hidden[0], #$hidden[1]", $e->getMessage());
        }
    }
}
