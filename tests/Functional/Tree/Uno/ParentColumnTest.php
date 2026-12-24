<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Creating a node with a `parent_id` has always hung it from that parent. Changing the column on
 * a node that exists wrote the column and nothing else, leaving the node inside the old parent by
 * its bounds and inside the new one by its link.
 */
class ParentColumnTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    #[Test]
    #[Group('F09')]
    #[Group('fixes')]
    public function changingTheParentColumnMovesTheSubtree(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $b = $this->node('b', $root);

        $a->parent_id = $b->getKey();
        $a->save();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'a'    => '3-6 L2 b',
                'a1'   => '4-5 L3 a',
                'b'    => '2-7 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F09')]
    #[Group('fixes')]
    public function associatingAParentMovesTheNode(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);

        $b->parent()->associate($a)->save();

        static::assertSame('3-4 L2 a', $this->shape()['b']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function aNodeCanNotBecomeItsOwnDescendantThroughTheColumn(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);

        $a->parent_id = $a1->getKey();

        try {
            $a->save();
            static::fail('The move should have been refused.');
        } catch (Exception $e) {
            static::assertSame('Can not move a node when the target node is child.', $e->getMessage());
        }

        $this->assertHealthy();
    }

    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function aParentThatDoesNotExistIsRefusedForAnExistingNode(): void
    {
        $a = $this->node('a', $this->node('root'));

        $a->parent_id = 999;

        try {
            $a->save();
            static::fail('The move should have been refused.');
        } catch (NotSupportedException $e) {
            static::assertStringContainsString('#999', $e->getMessage());
        }

        $this->assertHealthy();
    }

    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function clearingTheParentOnASingleTreeIsRefused(): void
    {
        $a = $this->node('a', $this->node('root'));

        $a->parent_id = null;

        try {
            $a->save();
            static::fail('The promotion should have been refused.');
        } catch (Exception $e) {
            static::assertStringContainsString('Model is not set to "MultiTree"', $e->getMessage());
        }

        $this->assertHealthy();
    }

    /**
     * The column is left alone by a save that is about something else.
     */
    #[Test]
    public function savingAnotherAttributeMovesNothing(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('b', $root);

        $before = $this->shape();

        $a->path = [1];
        $a->save();

        static::assertSame($before, $this->shape());
    }
}
