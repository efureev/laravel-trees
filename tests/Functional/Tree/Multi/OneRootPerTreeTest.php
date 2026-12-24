<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\MultiCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * One root per tree is what `RootCheck` calls healthy and what the documentation promises. Four
 * ordinary calls could break it without raising anything.
 */
class OneRootPerTreeTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<MultiCategory>
     */
    protected static function modelClass(): string
    {
        return MultiCategory::class;
    }

    #[Test]
    #[Group('F12')]
    #[Group('fixes')]
    public function aSecondRootInAnOccupiedTreeIsRefused(): void
    {
        static::model(['title' => 'first'])->setTree(7)->makeRoot()->save();

        try {
            static::model(['title' => 'second'])->setTree(7)->makeRoot()->save();
            static::fail('A second root should have been refused.');
        } catch (UniqueRootException) {
            static::assertSame(['first' => 't7 1-2 L0 -'], $this->shape());
        }
    }

    #[Test]
    #[Group('F12')]
    #[Group('fixes')]
    public function promotingIntoAnOccupiedTreeIsRefused(): void
    {
        static::model(['title' => 'first'])->setTree(7)->makeRoot()->save();
        $child = $this->node('child', $this->node('other'));

        $before = $this->shape();

        try {
            $child->setTree(7)->makeRoot()->save();
            static::fail('A second root should have been refused.');
        } catch (UniqueRootException) {
            static::assertSame($before, $this->shape());
        }
    }

    #[Test]
    #[Group('F12')]
    #[Group('fixes')]
    public function movingANodeBesideARootIsRefused(): void
    {
        $child = $this->node('child', $this->node('one'));
        $root  = $this->node('two');

        $before = $this->shape();

        foreach (['insertBefore', 'insertAfter'] as $method) {
            try {
                $this->fresh($child)->$method($root)->save();
                static::fail("$method() should have been refused.");
            } catch (UniqueRootException $e) {
                static::assertSame('Can not move a node before/after root.', $e->getMessage());
            }
        }

        static::assertSame($before, $this->shape());
    }

    /**
     * Whether anything else changed on the model must not decide whether the tree is renumbered.
     */
    #[Test]
    #[Group('F13')]
    #[Group('fixes')]
    public function makeRootOnARootLeavesItInItsTree(): void
    {
        $root = $this->node('root');
        $this->node('child', $root);

        $root->path = [1];
        $root->makeRoot()->save();

        static::assertSame(
            [
                'root'  => 't1 1-4 L0 -',
                'child' => 't1 2-3 L1 root',
            ],
            $this->shape()
        );
        static::assertSame([1], $root->refresh()->path);
    }

    #[Test]
    #[Group('F14')]
    #[Group('fixes')]
    public function aRootTakesItsTreeAlongToANewId(): void
    {
        $root = $this->node('root');
        $this->node('child', $root);

        $root->setTree(42)->saveAsRoot();

        $moved = [
            'root'  => 't42 1-4 L0 -',
            'child' => 't42 2-3 L1 root',
        ];
        static::assertSame($moved, $this->shape());

        $this->fresh($root)->setTree(42)->save();
        static::assertSame($moved, $this->shape());
    }

    #[Test]
    #[Group('F15')]
    #[Group('fixes')]
    public function aChildCanNotChangeTreeOnItsOwn(): void
    {
        $child = $this->node('child', $this->node('root'));

        $before = $this->shape();

        try {
            $child->setTree(9)->save();
            static::fail('The change should have been refused.');
        } catch (Exception) {
            static::assertSame($before, $this->shape());
        }
    }

    #[Test]
    #[Group('F09')]
    #[Group('fixes')]
    public function changingTheParentColumnMovesTheSubtreeToTheOtherTree(): void
    {
        $child = $this->node('child', $this->node('one'));
        $this->node('leaf', $child);
        $two = $this->node('two');

        $child->parent_id = $two->getKey();
        $child->save();

        static::assertSame(
            [
                'one'   => 't1 1-2 L0 -',
                'child' => 't2 2-5 L1 two',
                'leaf'  => 't2 3-4 L2 child',
                'two'   => 't2 1-6 L0 -',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F09')]
    #[Group('fixes')]
    public function clearingTheParentColumnPromotesTheNode(): void
    {
        $child = $this->node('child', $this->node('root'));
        $this->node('leaf', $child);

        $child->parent_id = null;
        $child->save();

        static::assertSame(
            [
                'root'  => 't1 1-2 L0 -',
                'child' => 't2 1-4 L0 -',
                'leaf'  => 't2 2-3 L1 child',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * It used to come out as the root of a new tree with a parent that was not there.
     */
    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function aNewNodeWithAParentThatDoesNotExistIsRefused(): void
    {
        $node            = static::model(['title' => 'orphan']);
        $node->parent_id = 999;

        try {
            $node->save();
            static::fail('The node should have been refused.');
        } catch (NotSupportedException $e) {
            static::assertStringContainsString('#999', $e->getMessage());
        }

        static::assertSame([], $this->shape());
    }

    /**
     * The node left its tree through another object, and this one still names the old tree.
     */
    #[Test]
    #[Group('F16')]
    #[Group('fixes')]
    public function aNodeThatChangedTreesElsewhereIsMovedFromTheTreeItIsIn(): void
    {
        $child = $this->node('child', $this->node('one'));
        $this->node('leaf', $child);
        $two = $this->node('two');
        $six = $this->node('six', $two);

        $stale = $this->fresh($child);
        $child->appendTo($two)->save();
        $stale->appendTo($six)->save();

        static::assertSame(
            [
                'one'   => 't1 1-2 L0 -',
                'child' => 't2 3-6 L2 six',
                'leaf'  => 't2 4-5 L3 child',
                'two'   => 't2 1-8 L0 -',
                'six'   => 't2 2-7 L1 two',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F20')]
    #[Group('fixes')]
    public function whereAncestorOfStaysInsideTheTreeOfTheNode(): void
    {
        $leaf = null;

        foreach (['one', 'two'] as $name) {
            $leaf = $this->node("leaf $name", $this->node("mid $name", $this->node("root $name")));
        }

        static::assertSame(
            [
                'root two',
                'mid two',
            ],
            MultiCategory::query()->whereAncestorOf($this->fresh($leaf))->pluck('title')->all()
        );
    }

    /**
     * A cache is cleared by it: the tree the node has left and the one it is in.
     */
    #[Test]
    public function thePromotedNodeTellsWhatHasChanged(): void
    {
        $node = $this->node('a', $this->node('root'));
        $node->setTree(42)->makeRoot()->save();

        static::assertTrue($node->wasChanged('tree_id'));
        static::assertTrue($node->wasChanged('parent_id'));
        static::assertSame([42, false], [$node->treeValue(), $node->isDirty()]);

        $other = $this->node('b', $this->node('other'));
        $other->makeRoot()->forceSave();
        static::assertTrue($other->wasChanged('parent_id'));
    }
}
