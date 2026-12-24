<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\MultiCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A root that became a child, and a child that became a root, through another object.
 */
class StaleParentTest extends AbstractFunctionalTreeTestCase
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
    #[Group('F07')]
    #[Group('fixes')]
    public function aRootThatBecameAChildIsPromotedAgain(): void
    {
        $one   = $this->node('one');
        $two   = $this->node('two');
        $stale = $this->fresh($two);
        $two->appendTo($one)->save();

        $stale->title = 'again';
        $stale->makeRoot()->save();

        static::assertSame(['one' => 't1 1-2 L0 -', 'again' => 't2 1-2 L0 -'], $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F15')]
    #[Group('fixes')]
    public function aRootThatBecameAChildCanNotChangeTreeOnItsOwn(): void
    {
        $one   = $this->node('one');
        $two   = $this->node('two');
        $stale = $this->fresh($two);
        $two->appendTo($one)->save();
        $before = $this->shape();

        try {
            $stale->setTree(9)->save();
            static::fail('It is not a root any more.');
        } catch (Exception $e) {
            static::assertStringContainsString('on its own', $e->getMessage());
        }

        static::assertSame($before, $this->shape());
    }

    #[Test]
    #[Group('F07')]
    #[Group('fixes')]
    public function aChildThatBecameARootIsHungBack(): void
    {
        $one   = $this->node('one');
        $child = $this->node('child', $one);
        $stale = $this->fresh($child);
        $child->makeRoot()->save();

        $stale->title = 'back';
        $stale->appendTo($one)->save();

        static::assertSame(['one' => 't1 1-4 L0 -', 'back' => 't1 2-3 L1 one'], $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F08')]
    #[Group('fixes')]
    public function aNodeThatHasJustChangedTreesCanBeReordered(): void
    {
        $child = $this->node('child', $this->node('one'));
        $two   = $this->node('two');
        $this->node('first', $two);

        $child->appendTo($two)->save();
        static::assertSame(2, $child->treeValue());

        static::assertTrue($child->up());
        static::assertSame('t2 2-3 L1 two', $this->shape()['child']);
        $this->assertHealthy();
    }

    /**
     * The database had the new id and the object the old one, so every query built from it
     * looked into a tree that was not there.
     */
    #[Test]
    #[Group('F08')]
    #[Group('fixes')]
    public function aRootKnowsTheTreeItWasGiven(): void
    {
        $root = $this->node('root');
        $this->node('leaf', $root);
        $root = $this->fresh($root);
        $seen = null;

        MultiCategory::updated(
            static function (MultiCategory $node) use (&$seen) {
                $seen = $node->tree_id;
            }
        );

        $root->setTree(500)->save();

        static::assertSame(500, $seen);
        static::assertSame(500, $root->treeValue());
        static::assertTrue($root->wasChanged('tree_id'));
        static::assertFalse($root->isDirty());
        static::assertSame(['leaf'], $root->descendants->pluck('title')->all());
        static::assertSame(['root' => 't500 1-4 L0 -', 'leaf' => 't500 2-3 L1 root'], $this->shape());
    }

    #[Test]
    #[Group('F08')]
    #[Group('fixes')]
    public function aPromotedNodeKnowsItsTree(): void
    {
        $root = $this->node('root');

        foreach ([null, 77] as $tree) {
            $child = $this->node('child', $root);
            $this->node('leaf', $child);

            if ($tree !== null) {
                $child->setTree($tree);
            }

            $child->makeRoot()->save();

            static::assertSame($this->fresh($child)->getBounds(), $child->getBounds());
            static::assertSame(($tree ?? 2), $child->treeValue());
            $this->assertHealthy();
        }
    }
}
