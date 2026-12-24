<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Where a table with many trees in it answers otherwise than one with a single one, and what only
 * makes sense between two trees. `other(x(x1) y)` is the tree that `plant()` grows by itself.
 */
trait ManyTrees
{
    #[Test]
    #[Group('C20')]
    public function anotherRootStartsAnotherTree(): void
    {
        $this->plant('root(a)');

        $this->make('new')->makeRoot()->save();
        $this->make('newer')->saveAsRoot();

        $this->assertForest('root(a) new newer');
        static::assertCount(
            4,
            array_unique(
                array_map(
                    fn(string $title) => $this->node($title)->treeValue(),
                    [
                        'root',
                        'new',
                        'newer',
                        'other',
                    ]
                )
            )
        );
    }

    #[Test]
    #[Group('C21')]
    public function aNewNodeWithoutAPlaceStartsATree(): void
    {
        $this->plant('root(a)');

        $this->make('new')->save();
        static::modelClass()::create(['title' => 'newer']);

        $this->assertForest('root(a) new newer');
    }

    #[Test]
    #[Group('C22')]
    public function aRootIsCreatedInTheTreeChosenForIt(): void
    {
        $this->plant('root(a)');
        $tree = $this->freeTreeId();

        $this->make('new')->setTree($tree)->makeRoot()->save();
        $this->make('below')->appendTo($this->node('new'))->save();

        $this->assertForest('root(a) new(below)');
        static::assertSame($tree, $this->node('new')->treeValue());
        static::assertSame($tree, $this->node('below')->treeValue());
    }

    #[Test]
    #[Group('C23')]
    #[Group('refused')]
    public function aRootInAnOccupiedTreeIsRefused(): void
    {
        $this->plant('root(a)');
        $tree = $this->node('root')->treeValue();

        $this->assertRefused(
            UniqueRootException::class,
            fn() => $this->make('new')->setTree($tree)->makeRoot()->save()
        );
        $this->assertRefused(UniqueRootException::class, fn() => $this->make('new')->setTree($tree)->save());
    }

    #[Test]
    #[Group('M20')]
    public function aNodeIsPromotedToARootWithItsBranch(): void
    {
        $this->plant('root(a(a1(a11)) b)');

        $node = $this->node('a1');
        $node->makeRoot()->save();
        $this->assertForest('root(a b) a1(a11)');
        static::assertTrue($node->isEqualTo($this->node('a1')));

        $this->node('a')->saveAsRoot();
        $this->assertForest('root(b) a a1(a11)');
    }

    #[Test]
    #[Group('M21')]
    public function aNodeThatLosesItsParentIsPromoted(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a');
        $node->setAttribute((string)$node->parentAttribute(), null);

        $node->save();

        $this->assertForest('root(b) a(a1)');
    }

    #[Test]
    #[Group('M22')]
    public function aNodeIsPromotedIntoTheTreeChosenForIt(): void
    {
        $this->plant('root(a(a1) b)');
        $tree = $this->freeTreeId();

        $this->node('a')->setTree($tree)->makeRoot()->save();

        $this->assertForest('root(b) a(a1)');
        static::assertSame($tree, $this->node('a')->treeValue());
        static::assertSame($tree, $this->node('a1')->treeValue());
    }

    #[Test]
    #[Group('M23')]
    #[Group('refused')]
    public function aNodeIsNotPromotedIntoAnOccupiedTree(): void
    {
        $this->plant('root(a(a1) b)');

        $tree = $this->node('other')->treeValue();

        $this->assertRefused(
            UniqueRootException::class,
            fn() => $this->node('a')->setTree($tree)->makeRoot()->save()
        );
    }

    /**
     * The root among them, which leaves nothing of the tree it was the root of.
     */
    #[Test]
    #[Group('M24')]
    public function everyNodeGoesToEveryPlaceInAnotherTree(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $forest = Forest::parse('root(a(a1 a2) b) other(x(x1) y)');

        foreach (['root', 'a', 'a1', 'a2', 'b'] as $title) {
            foreach (['other', 'x', 'x1', 'y'] as $target) {
                foreach (self::PLACES as $place) {
                    $this->onceOnly(
                        fn() => $this->assertMoves($forest, $this->node($title), $place, $this->node($target))
                    );
                }
            }
        }
    }

    #[Test]
    #[Group('M25')]
    public function aChangedParentColumnMovesTheNodeToAnotherTree(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('x')->getKey());

        $node->save();

        $this->assertForest('root(b) other(x(x1 a(a1)) y)');
    }

    #[Test]
    #[Group('M26')]
    public function aRootTakesItsTreeToANewId(): void
    {
        $this->plant('root(a(a1) b)');
        $tree = $this->freeTreeId();

        $this->node('root')->setTree($tree)->save();

        $this->assertForest('root(a(a1) b)');
        foreach (['root', 'a', 'a1', 'b'] as $title) {
            static::assertSame($tree, $this->node($title)->treeValue(), $title);
        }
    }

    #[Test]
    #[Group('M27')]
    #[Group('refused')]
    public function aTreeIsNotGivenAnIdThatIsTaken(): void
    {
        $this->plant('root(a)');
        $tree = $this->node('other')->treeValue();

        $this->assertRefused(
            UniqueRootException::class,
            fn() => $this->node('root')->setTree($tree)->save()
        );
    }

    #[Test]
    #[Group('M28')]
    #[Group('refused')]
    public function aNodeDoesNotLeaveItsTreeOnItsOwn(): void
    {
        $this->plant('root(a(a1) b)');

        foreach ([$this->freeTreeId(), $this->node('other')->treeValue()] as $tree) {
            $this->assertRefused(Exception::class, fn() => $this->node('a')->setTree($tree)->save());
        }
    }

    #[Test]
    #[Group('D08')]
    public function theLastNodeOfATreeIsDeleted(): void
    {
        $this->plant('root');

        $this->node('root')->forceDelete();

        $this->assertForest('');
    }

    #[Test]
    #[Group('Q20')]
    public function oneTreeIsReadOutOfMany(): void
    {
        $this->plant('root(a)');
        $query = static fn() => static::model()->newQuery();

        static::assertEqualsCanonicalizing(['root', 'other'], $this->titles($query()->root()->get()));
        static::assertSame(
            [
                'root',
                'a',
            ],
            $this->titles($query()->byTree($this->node('root')->treeValue())->defaultOrder()->get())
        );
        static::assertSame([], $this->titles($query()->byTree($this->freeTreeId())->get()));
        static::assertFalse($this->node('x')->isDescendantOf($this->node('root')));
        static::assertCount(2, $query()->defaultOrder()->get()->toTree());
    }

    /**
     * They share a parent, which is none. `prevSiblings()` and `nextSiblings()` stay in the tree.
     */
    #[Test]
    #[Group('Q21')]
    public function theSiblingsOfARootAreTheOtherRoots(): void
    {
        $this->plant('root(a) two');

        static::assertEqualsCanonicalizing(['two', 'other'], $this->titles($this->node('root')->siblings()->get()));
        static::assertEqualsCanonicalizing(
            [
                'root',
                'two',
                'other',
            ],
            $this->titles($this->node('root')->siblingsAndSelf()->get())
        );
    }

    #[Test]
    #[Group('H10')]
    public function everyTreeIsRepairedAndCounted(): void
    {
        $this->plant('root(a(a1) b)');
        $this->damage(['left' => 40, 'right' => 41], 'a1', 'x1');
        $this->assertBroken();

        $changed = static::modelClass()::fixMultiTree();

        static::assertEquals(
            [
                $this->node('root')->treeValue()  => 1,
                $this->node('other')->treeValue() => 1,
            ],
            $changed
        );
        $this->assertForest('root(a(a1) b) other(x(x1) y)');
    }

    #[Test]
    #[Group('H11')]
    public function aBranchFiledUnderAnotherTreeComesBackToItsParent(): void
    {
        $this->plant('root(a(a1) b)');
        $this->damage(['tree' => $this->node('other')->treeValue()], 'a', 'a1');
        $this->assertBroken();

        static::modelClass()::fixMultiTree();

        $this->assertForest('root(a(a1) b) other(x(x1) y)');
        $this->assertHealthy();
    }

    #[Test]
    #[Group('E17')]
    #[Group('F45')]
    #[Group('fixes')]
    public function aListenerMayAddANodeWhileAnotherIsPromoted(): void
    {
        $this->plant('root(a(a1) b(b1 b2) c)');
        $this->listen('updating', fn() => $this->make('extra')->prependTo($this->node('root'))->save());

        $this->node('b')->makeRoot()->save();

        $this->assertForest('b(b1 b2) root(extra a(a1) c)');
    }

    /**
     * A shop, a site, a language: the tree is known to a listener, or the parent is.
     */
    #[Test]
    #[Group('E18')]
    #[Group('F48')]
    #[Group('fixes')]
    public function aListenerMayGiveANewNodeAParentOrATree(): void
    {
        $this->plant('root(a)');
        $column = (string)static::model()->parentAttribute();
        $value  = $this->node('a')->getKey();

        $this->listen(
            'creating',
            static function (AbstractModel $node) use (&$column, &$value) {
                $node->setAttribute($column, $value);
            }
        );

        $this->make('new')->save();
        $this->make('newer')->makeRoot()->save();
        $this->assertForest('root(a(new newer))');

        $column = (string)static::model()->treeAttribute();
        $value  = $this->freeTreeId();
        $this->make('shop')->save();
        $this->assertForest('root(a(new newer)) shop');
        static::assertSame($value, $this->node('shop')->treeValue());

        // It has a root by now.
        $this->assertRefused(UniqueRootException::class, fn() => $this->make('another')->save());
    }

    /**
     * The generator has been asked, and somebody else was given the same answer meanwhile.
     */
    #[Test]
    #[Group('E19')]
    public function aListenerMayStartATreeWhileAnotherIsStarted(): void
    {
        $this->plant('root(a)');
        $this->listen('creating', fn() => $this->make('log')->makeRoot()->save());

        $this->make('new')->makeRoot()->save();

        $this->assertForest('log new root(a)');
    }

    /**
     * It may have passed the id on already: to a cache, to a table of settings.
     */
    #[Test]
    #[Group('E19')]
    public function theTreeAListenerIsToldIsTheOneTheRootGets(): void
    {
        $this->plant('root(a)');
        $told = null;
        $this->listen(
            'creating',
            static function (AbstractModel $node) use (&$told) {
                $told = $node->treeValue();
            }
        );

        $this->make('new')->makeRoot()->save();

        static::assertNotNull($told);
        static::assertSame($told, $this->node('new')->treeValue());
    }

    #[Test]
    #[Group('E17')]
    public function aListenerMayKeepANodeFromBecomingARoot(): void
    {
        $this->plant('root(a(a1) b)');
        $parent = $this->node('b')->getKey();
        $this->listen(
            'updating',
            static function (AbstractModel $node) use ($parent) {
                $node->setAttribute((string)$node->parentAttribute(), $parent);
            }
        );

        $this->node('a')->setTree($this->freeTreeId())->makeRoot()->save();

        $this->assertForest('root(b(a(a1)))');
    }

    #[Test]
    #[Group('E17')]
    public function aListenerMayTakeTheTreeOfARootBack(): void
    {
        $this->plant('root(a(a1) b)');
        $own   = $this->node('a')->treeValue();
        $asked = $this->freeTreeId();
        $this->listen('updating', static fn(AbstractModel $node) => $node->setTree($own));

        $this->node('a')->setTree($asked)->makeRoot()->save();

        $this->assertForest('a(a1) root(b)');
        static::assertNotSame($asked, $this->node('a')->treeValue());
    }
}
