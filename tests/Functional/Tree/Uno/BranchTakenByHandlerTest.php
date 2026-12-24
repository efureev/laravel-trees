<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\CallbackChildrenHandler;
use Fureev\Trees\Tests\models\v5\HardCallbackCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A handler that answers a delete with `deleteWithChildren()`. The room of the branch was closed
 * by that call and then once more by the delete it came from.
 */
class BranchTakenByHandlerTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<HardCallbackCategory>
     */
    protected static function modelClass(): string
    {
        return HardCallbackCategory::class;
    }

    protected function tearDown(): void
    {
        CallbackChildrenHandler::$callback = null;

        parent::tearDown();
    }

    #[Test]
    #[Group('F26')]
    #[Group('fixes')]
    public function theRoomIsClosedOnce(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);

        foreach (['b', 'c', 'd', 'e'] as $title) {
            $this->node($title, $root);
        }

        CallbackChildrenHandler::$callback = static fn(HardCallbackCategory $node) => $node->deleteWithChildren();

        $this->fresh($a)->delete();

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'b'    => '2-3 L1 root',
                'c'    => '4-5 L1 root',
                'd'    => '6-7 L1 root',
                'e'    => '8-9 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }
}
