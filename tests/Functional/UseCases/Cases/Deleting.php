<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Closure;
use Fureev\Trees\Exceptions\DeletedNodeHasChildrenException;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

trait Deleting
{
    /**
     * Does it to every node there is, once through an object read just now and once through one
     * whose bounds somebody else has shifted since.
     *
     * @param Closure(AbstractModel): mixed $call
     * @param Closure(Forest, string): Forest $expected
     */
    private function assertForEveryNode(Closure $call, Closure $expected): void
    {
        $before = $this->plant('root(a(a1 a2) b(b1(b11)) c)');
        $after  = $before->move('z', 'prependTo', 'root');

        foreach (array_diff($before->titles(), ['root']) as $title) {
            $this->onceOnly(
                function () use ($call, $expected, $before, $title) {
                    $call($this->node($title));
                    $this->assertForest($expected($before, $title), "$title:");
                }
            );

            $this->onceOnly(
                function () use ($call, $expected, $after, $title) {
                    $node = $this->node($title);
                    $this->make('z')->prependTo($this->node('root'))->save();

                    $call($node);
                    $this->assertForest($expected($after, $title), "$title, out of date:");
                }
            );
        }
    }

    #[Test]
    #[Group('D01')]
    public function aNodeIsDeletedWithEverythingBelowIt(): void
    {
        $this->assertForEveryNode(
            static fn(AbstractModel $node) => $node->deleteWithChildren(),
            static fn(Forest $forest, string $title) => $forest->cut($title)
        );
    }

    #[Test]
    #[Group('D02')]
    public function theChildrenAreLiftedToTheParent(): void
    {
        $this->assertForEveryNode(
            static fn(AbstractModel $node) => $node->moveChildrenToParent(),
            static fn(Forest $forest, string $title) => $forest->lift($title)
        );
    }

    #[Test]
    #[Group('D03')]
    #[Group('refused')]
    public function theChildrenOfARootHaveNowhereToGo(): void
    {
        $this->plant('root(a(a1) b)');

        $this->assertRefused(Exception::class, fn() => $this->node('root')->moveChildrenToParent());
    }

    #[Test]
    #[Group('D04')]
    #[Group('refused')]
    public function aRootWithChildrenIsNotDeleted(): void
    {
        $this->plant('root(a(a1) b)');

        $this->assertRefused(
            DeletedNodeHasChildrenException::class,
            fn() => $this->node('root')->delete()
        );
    }

    /**
     * A button pressed twice. The numbers the branch had belong to the nodes after it by now.
     */
    #[Test]
    #[Group('D14')]
    #[Group('refused')]
    public function aBranchIsNotDeletedTwiceThroughOneObject(): void
    {
        $this->plant('root(a(a1) b(b1) c)');
        $a = $this->node('a');
        $a->deleteWithChildren();
        $this->assertForest('root(b(b1) c)');

        $this->assertRefused(ModelNotFoundException::class, static fn() => $a->deleteWithChildren());
        $this->assertRefused(ModelNotFoundException::class, static fn() => $a->removeDescendants());

        static::assertNull($a->delete());
        $this->assertForest('root(b(b1) c)');
    }

    #[Test]
    #[Group('D05')]
    public function aWholeTreeIsDeletedFromItsRoot(): void
    {
        $this->plant('root(a(a1) b)');

        $this->node('root')->deleteWithChildren();

        $this->assertForest('');
        $this->make('again')->makeRoot()->save();
        $this->assertForest('again');
    }
}
