<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Any write to a tree renumbers rows that objects already in memory know nothing about. The
 * package re-read the node a write was aimed *at*, never the one being written, so a node loaded
 * before somebody else's insert took its own outdated bounds for the truth: a move scattered the
 * tree, and `removeDescendants()` deleted whoever sat at the old numbers by now.
 */
class StaleNodeTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    /**
     * root -> a (-> a1), b, c — and then two nodes put in front of them all, so every object
     * returned here is four behind its row.
     *
     * @return array<string, Category>
     */
    private function staleTree(): array
    {
        $root  = $this->node('root');
        $a     = $this->node('a', $root);
        $nodes = [
            'root' => $root,
            'a'    => $a,
            'a1'   => $this->node('a1', $a),
            'b'    => $this->node('b', $root),
            'c'    => $this->node('c', $root),
        ];

        $nodes = array_map(fn(Category $node) => $this->fresh($node), $nodes);

        foreach (['y', 'x'] as $title) {
            static::model(['title' => $title])->prependTo($this->fresh($root))->save();
        }

        static::assertSame(2, $nodes['a']->leftValue());
        static::assertSame(6, $this->fresh($nodes['a'])->leftValue());

        return $nodes;
    }

    #[Test]
    #[Group('F01')]
    #[Group('fixes')]
    public function aStaleNodeMovesFromWhereItReallyIs(): void
    {
        $nodes = $this->staleTree();

        $nodes['a']->appendTo($nodes['c'])->save();

        static::assertSame(
            [
                'root' => '1-14 L0 -',
                'a'    => '9-12 L2 c',
                'a1'   => '10-11 L3 a',
                'b'    => '6-7 L1 root',
                'c'    => '8-13 L1 root',
                'y'    => '4-5 L1 root',
                'x'    => '2-3 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F02')]
    #[Group('fixes')]
    public function removingTheDescendantsOfAStaleNodeSparesItsNeighbours(): void
    {
        $nodes = $this->staleTree();

        $nodes['a']->removeDescendants();

        static::assertSame(
            [
                'root' => '1-12 L0 -',
                'a'    => '6-7 L1 root',
                'b'    => '8-9 L1 root',
                'c'    => '10-11 L1 root',
                'y'    => '4-5 L1 root',
                'x'    => '2-3 L1 root',
            ],
            $this->shape()
        );
        static::assertTrue($nodes['a']->isLeaf());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F03')]
    #[Group('fixes')]
    public function liftingTheChildrenOfAStaleNodeSparesItsNeighbours(): void
    {
        $nodes = $this->staleTree();

        $nodes['a']->moveChildrenToParent();

        static::assertSame('6-7 L1 root', $this->shape()['a']);
        static::assertSame('8-9 L1 root', $this->shape()['a1']);
        static::assertSame('10-11 L1 root', $this->shape()['b']);
        $this->assertHealthy();
    }

    /**
     * Reordering a list loaded once, node after node, is what a drag-and-drop screen does.
     */
    #[Test]
    #[Group('F04')]
    #[Group('fixes')]
    public function aStaleNodeSwapsWithTheSiblingItHasNow(): void
    {
        $nodes = $this->staleTree();

        static::assertTrue($nodes['b']->up());
        static::assertSame(
            [
                'x',
                'y',
                'b',
                'a',
                'c',
            ],
            $nodes['root']->children()->pluck('title')->all()
        );

        static::assertTrue($nodes['a']->down());
        static::assertSame(
            [
                'x',
                'y',
                'b',
                'c',
                'a',
            ],
            $nodes['root']->children()->pluck('title')->all()
        );
        $this->assertHealthy();
    }

    /**
     * The target changed parents through another object. Its bounds were read back and its
     * parent was not, so the node landed beside it by one and elsewhere by the other.
     */
    #[Test]
    #[Group('F05')]
    #[Group('fixes')]
    public function aNodePlacedBesideAStaleTargetSharesItsParent(): void
    {
        $nodes = $this->staleTree();

        $this->fresh($nodes['b'])->appendTo($nodes['c'])->save();

        $nodes['a1']->insertAfter($nodes['b'])->save();
        static::assertSame('c', array_last(explode(' ', $this->shape()['a1'])));
        $this->assertHealthy();

        static::model(['title' => 'new'])->insertBefore($nodes['b'])->save();
        static::assertSame('c', array_last(explode(' ', $this->shape()['new'])));
        $this->assertHealthy();
    }

    /**
     * The row went away while the object was held. There is nothing to move, and saying so beats
     * renumbering the tree around a node that is not in it.
     */
    #[Test]
    #[Group('F06')]
    #[Group('fixes')]
    public function aNodeWhoseRowIsGoneIsNotMoved(): void
    {
        $nodes = $this->staleTree();
        $this->fresh($nodes['b'])->delete();
        $before = $this->shape();

        try {
            $nodes['b']->appendTo($nodes['c'])->save();
            static::fail('A node that is gone was moved');
        } catch (ModelNotFoundException $e) {
            static::assertSame([$nodes['b']->getKey()], $e->getIds());
        }

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    public function aRootHasNoSiblingToSwapWith(): void
    {
        $root = $this->staleTree()['root'];

        static::assertFalse($root->up());
        static::assertFalse($root->down());
        $this->assertHealthy();
    }

    /**
     * A forced save with nothing to write names the parent column, and wrote the one it remembered.
     */
    #[Test]
    #[Group('F50')]
    #[Group('fixes')]
    public function aForcedSaveDoesNotWriteAnOldParentBack(): void
    {
        $nodes = $this->staleTree();
        $this->fresh($nodes['a1'])->appendTo($nodes['b'])->save();
        $before = $this->shape();

        static::assertTrue($nodes['a1']->forceSave());
        static::assertSame($before, $this->shape());
        static::assertSame($nodes['b']->getKey(), $nodes['a1']->parentValue());
    }

    #[Test]
    public function aNodePlacedBesideItselfStaysWhereItIs(): void
    {
        $nodes = $this->staleTree();
        $this->fresh($nodes['a1'])->appendTo($nodes['b'])->save();
        $before = $this->shape();

        static::assertTrue($nodes['a1']->insertAfter($nodes['a1'])->forceSave());
        static::assertSame($before, $this->shape());
    }

    #[Test]
    #[Group('F05')]
    #[Group('fixes')]
    public function aNewNodePlacedBesideAStaleTargetSharesItsParent(): void
    {
        $nodes = $this->staleTree();
        $this->fresh($nodes['a1'])->appendTo($nodes['b'])->save();

        static::model(['title' => 'new'])->insertAfter($nodes['a1'])->save();

        static::assertStringEndsWith(' L2 b', $this->shape()['new']);
        $this->assertHealthy();
    }
}
