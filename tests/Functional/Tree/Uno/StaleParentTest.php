<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\StampedCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The parent of a node changed through another object. The one in hand still names the old one,
 * so a move back under it looked like no change at all: the bounds went and the column stayed.
 */
class StaleParentTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<StampedCategory>
     */
    protected static function modelClass(): string
    {
        return StampedCategory::class;
    }

    /**
     * root -> x, b (-> b1, a), and an `a` that still thinks it is under the root.
     *
     * @return array<string, StampedCategory>
     */
    private function staleTree(): array
    {
        $root  = $this->node('root');
        $nodes = [
            'root' => $root,
            'x'    => $this->node('x', $root),
            'a'    => $this->node('a', $root),
            'b'    => $this->node('b', $root),
        ];

        $this->node('b1', $nodes['b']);

        $stale = $this->fresh($nodes['a']);
        $this->fresh($nodes['a'])->appendTo($nodes['b'])->save();
        $this->travel(1)->minutes();

        return (['a' => $stale] + $nodes);
    }

    #[Test]
    #[Group('F04')]
    #[Group('fixes')]
    public function itSwapsWithTheSiblingItHasNow(): void
    {
        $nodes = $this->staleTree();

        static::assertTrue($nodes['a']->up());

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'x'    => '2-3 L1 root',
                'a'    => '5-6 L2 b',
                'b'    => '4-9 L1 root',
                'b1'   => '7-8 L2 b',
            ],
            $this->shape()
        );
        static::assertFalse($nodes['a']->up());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F07')]
    #[Group('fixes')]
    public function itMovesBackUnderTheParentItRemembers(): void
    {
        $nodes = $this->staleTree();

        $nodes['a']->prependTo($nodes['root'])->forceSave();

        static::assertSame('2-3 L1 root', $this->shape()['a']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F07')]
    #[Group('fixes')]
    public function anotherChangedColumnDoesNotHideTheParent(): void
    {
        $nodes = $this->staleTree();

        $nodes['a']->title = 'a2';
        $nodes['a']->appendTo($nodes['root'])->save();

        static::assertSame('8-9 L1 root', $this->shape()['a2']);
        $this->assertHealthy();
    }

    /**
     * The object knows where its own move took it.
     */
    #[Test]
    #[Group('F08')]
    #[Group('fixes')]
    public function aMovedNodeKnowsWhereItIs(): void
    {
        $nodes = $this->staleTree();

        foreach (['x', 'b1', 'x'] as $target) {
            $sibling = StampedCategory::query()->where('title', $target)->first();
            $nodes['a']->insertAfter($sibling)->forceSave();

            static::assertSame($this->fresh($nodes['a'])->getBounds(), $nodes['a']->getBounds());
        }

        $this->assertHealthy();
    }

    /**
     * A form sends the parent along whether it was changed or not, and as text. The object has not
     * heard that the node is there already, which does not make it a move to the end of the row.
     */
    #[Test]
    #[Group('K25')]
    #[TestWith([false])]
    #[TestWith([true])]
    public function theParentTheRowHasAlreadyIsNotAMove(bool $isText): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->staleTree();
        $this->node('b2', $b);
        $before = $this->shape();

        $a->parent_id = $isText ? (string)$b->getKey() : $b->getKey();
        $a->save();

        static::assertSame($before, $this->shape());
        static::assertSame($this->fresh($a)->leftValue(), $a->leftValue());
        static::assertSame($this->fresh($a)->levelValue(), $a->levelValue());
    }
}
