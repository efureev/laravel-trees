<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\CallbackCategory;
use Fureev\Trees\Tests\models\v5\CallbackChildrenHandler;
use Fureev\Trees\Tests\models\v5\RemovingDeleter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * What a delete strategy of the application's own may do to the tree, and what the delete that
 * called it has to make of it afterwards.
 */
class ChildrenHandoverTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<CallbackCategory>
     */
    protected static function modelClass(): string
    {
        return CallbackCategory::class;
    }

    protected function tearDown(): void
    {
        CallbackChildrenHandler::$callback = null;
        RemovingDeleter::$callback         = null;

        parent::tearDown();
    }

    /**
     * @return array<string, CallbackCategory> root -> box, a (-> a1 -> a2), b, c
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $box  = $this->node('box', $root);
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $this->node('a2', $a1);
        $this->node('b', $root);
        $this->node('c', $root);

        return [
            'box' => $this->fresh($box),
            'a'   => $this->fresh($a),
        ];
    }

    #[Test]
    #[Group('F26')]
    #[Group('fixes')]
    public function aHandlerMayMoveTheChildrenSomewhereElse(): void
    {
        [
            'box' => $box,
            'a'   => $a,
        ] = $this->tree();

        CallbackChildrenHandler::$callback = static fn(CallbackCategory $node) => $node
            ->children()
            ->get()
            ->each(static fn(CallbackCategory $child) => $child->appendTo($box)->save());

        $a->forceDelete();

        static::assertSame(
            [
                'root' => '1-12 L0 -',
                'box'  => '2-7 L1 root',
                'a1'   => '3-6 L2 box',
                'a2'   => '4-5 L3 a1',
                'b'    => '8-9 L1 root',
                'c'    => '10-11 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F26')]
    #[Group('fixes')]
    public function aHandlerMayDeleteTheDescendants(): void
    {
        ['a' => $a] = $this->tree();

        CallbackChildrenHandler::$callback = static fn(CallbackCategory $node) => $node
            ->descendants()
            ->get()
            ->reverse()
            ->each(static fn(CallbackCategory $child) => $child->forceDelete());

        $a->forceDelete();

        static::assertSame(['root', 'box', 'b', 'c'], array_keys($this->shape()));
        $this->assertHealthy();
    }

    /**
     * The branch is gone and its room closed by the time the delete that asked gets its turn.
     */
    #[Test]
    public function aHandlerMayDeleteTheNodeTogetherWithTheChildren(): void
    {
        ['a' => $a] = $this->tree();

        CallbackChildrenHandler::$callback = static fn(CallbackCategory $node) => $node->deleteWithChildren();

        $a->forceDelete();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'box'  => '2-3 L1 root',
                'b'    => '4-5 L1 root',
                'c'    => '6-7 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * On a soft delete the package goes on to read `deleted_at` back, and there may be no row.
     */
    #[Test]
    #[Group('F26')]
    #[Group('fixes')]
    public function aDeleterMayRemoveTheRowsOfASoftDeletingModel(): void
    {
        ['a' => $a] = $this->tree();

        static::assertSame(3, $a->deleteWithChildren(false));
        static::assertFalse($a->exists);
    }

    /**
     * The refusal ends the purge, and the next delete is a plain one.
     */
    #[Test]
    public function aHandlerThatRefusesAPurgeLeavesNoTraceOfIt(): void
    {
        ['a' => $a] = $this->tree();
        $before     = $this->shape();

        CallbackChildrenHandler::$callback = static fn() => throw new Exception('Not with children.');

        try {
            $a->forceDelete();
            static::fail('The handler has refused.');
        } catch (Exception) {
        }

        static::assertSame($before, $this->shape());

        $a->delete();
        static::assertSame([...$before, 'a' => $before['a'] . ' trashed'], $this->shape());
    }

    /**
     * It may delete the node by a query of its own, and the room is closed once.
     */
    #[Test]
    public function aDeleterMayRemoveTheNodeThroughAQueryOfTheNode(): void
    {
        $this->tree();
        RemovingDeleter::$callback = static function (CallbackCategory $node) {
            $node->newNestedSetQuery()->descendantsQuery()->forceDelete();

            return $node->newModelQuery()->where('id', '=', $node->getKey())->forceDelete();
        };

        $this->fresh(CallbackCategory::query()->where('title', 'a')->firstOrFail())->deleteWithChildren();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'box'  => '2-3 L1 root',
                'b'    => '4-5 L1 root',
                'c'    => '6-7 L1 root',
            ],
            $this->shape()
        );
    }
}
