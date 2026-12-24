<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Targets a move has to turn down. `appendTo()` and `prependTo()` checked for them; the two
 * sibling forms did not, and wrote a node whose parent was itself.
 */
class RefusedTargetTest extends AbstractFunctionalTreeTestCase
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
    #[Group('F11')]
    #[Group('fixes')]
    public function aNodeCanNotBePlacedBesideItsOwnDescendant(): void
    {
        $a  = $this->node('a', $this->node('root'));
        $a1 = $this->node('a1', $a);
        $a2 = $this->node('a2', $a1);

        $before = $this->shape();

        foreach (['insertBefore', 'insertAfter'] as $method) {
            foreach ([$a1, $a2] as $target) {
                try {
                    $this->fresh($a)->$method($target)->save();
                    static::fail("$method() should have been refused.");
                } catch (Exception $e) {
                    static::assertSame('Can not move a node when the target node is child.', $e->getMessage());
                }
            }
        }

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F11')]
    #[Group('fixes')]
    public function aNodeCanNotBeMovedToANodeThatIsNotSaved(): void
    {
        $a = $this->node('a', $this->node('root'));

        $before = $this->shape();

        try {
            $a->appendTo(static::model(['title' => 'not saved']))->save();
            static::fail('The move should have been refused.');
        } catch (Exception $e) {
            static::assertSame(
                'Can not manipulate a node when the target node is a new record.',
                $e->getMessage()
            );
        }

        static::assertSame($before, $this->shape());
    }
}
