<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * For the models that remove the row.
 */
trait HardDeletes
{
    #[Test]
    #[Group('D10')]
    public function aDeletedNodeHandsItsChildrenToItsParent(): void
    {
        $this->assertForEveryNode(
            static fn(AbstractModel $node) => $node->delete(),
            static fn(Forest $forest, string $title) => $forest->lift($title)->cut($title)
        );
    }

    #[Test]
    #[Group('D11')]
    public function aBranchIsEmptiedAndTheNodeStays(): void
    {
        $this->assertForEveryNode(
            static fn(AbstractModel $node) => $node->removeDescendants(),
            static fn(Forest $forest, string $title) => array_reduce(
                array_slice($forest->branch($title), 1),
                static fn(Forest $left, string $below) => $left->lift($below)->cut($below),
                $forest
            )
        );
    }

    #[Test]
    #[Group('D12')]
    public function nodesAreDestroyedByTheirKeys(): void
    {
        $this->plant('root(a(a1 a2) b(b1) c)');

        $deleted = static::modelClass()::destroy(
            array_map(fn(string $title) => $this->node($title)->getKey(), ['a', 'b1', 'c'])
        );

        static::assertSame(3, $deleted);
        $this->assertForest('root(a1 a2 b)');
    }

    /**
     * Every object of the collection is read before the first delete, so all but one are out of
     * date by the time it is their turn.
     */
    #[Test]
    #[Group('D13')]
    public function aCollectionIsDeletedNodeByNode(): void
    {
        $this->plant('root(a(a1 a2(a21)) b(b1) c)');

        static::model()->newQuery()
            ->whereIn('title', ['a', 'a2', 'b', 'c'])
            ->get()
            ->each(static fn(AbstractModel $node) => $node->delete());

        $this->assertForest('root(a1 a21 b1)');
    }
}
