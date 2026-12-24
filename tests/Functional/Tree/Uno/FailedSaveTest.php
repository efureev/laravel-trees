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
 * A move read off `parent_id` belongs to the one save it was read for. When that save did not go
 * through, the move stayed pending and the next save of the object carried it out, whatever the
 * column said by then.
 */
class FailedSaveTest extends AbstractFunctionalTreeTestCase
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
     * @return array<string, Category> root -> a (-> a1), b
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $b    = $this->node('b', $root);

        return array_map(fn(Category $node) => $this->fresh($node), compact('root', 'a', 'a1', 'b'));
    }

    private function refuse(Category $node): void
    {
        try {
            $node->save();
        } catch (Exception) {
            return;
        }

        static::fail('The save should have been refused.');
    }

    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function aRefusedParentCanBeCorrected(): void
    {
        [
            'a'  => $a,
            'a1' => $a1,
            'b'  => $b,
        ] = $this->tree();

        $a->parent_id = $a1->getKey();
        $this->refuse($a);

        $a->parent_id = $b->getKey();
        $a->save();

        static::assertSame('3-6 L2 b', $this->shape()['a']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F10')]
    #[Group('fixes')]
    public function aRefusedParentIsForgottenByRefresh(): void
    {
        [
            'a'  => $a,
            'a1' => $a1,
        ]       = $this->tree();
        $before = $this->shape();

        foreach ([$a1->getKey(), null] as $parent) {
            $a->parent_id = $parent;
            $this->refuse($a);

            $a->refresh();
            $a->path = [1];
            static::assertTrue($a->save());
        }

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    public function aVetoedMoveIsNotCarriedOutLater(): void
    {
        [
            'root' => $root,
            'a'    => $a,
            'b'    => $b,
        ]       = $this->tree();
        $before = $this->shape();
        $veto   = true;

        Category::updating(
            static function () use (&$veto) {
                return $veto ? false : null;
            }
        );

        $b->parent_id = $a->getKey();
        static::assertFalse($b->save());

        $veto         = false;
        $b->parent_id = $root->getKey();
        $b->path      = [1];
        static::assertTrue($b->save());

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    /**
     * What was asked for by name does wait for another try.
     */
    #[Test]
    public function anExplicitMoveSurvivesAVeto(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ]     = $this->tree();
        $veto = true;

        Category::updating(
            static function () use (&$veto) {
                return $veto ? false : null;
            }
        );

        static::assertFalse($b->appendTo($a)->save());

        $veto = false;
        static::assertTrue($b->save());

        static::assertSame('5-6 L2 a', $this->shape()['b']);
        $this->assertHealthy();
    }

    /**
     * `increment()` announces an update and writes one column. The bounds moved, the parent
     * stayed.
     */
    #[Test]
    #[Group('F17')]
    #[Group('fixes')]
    public function anIncrementDoesNotMoveTheNode(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ]       = $this->tree();
        $before = $this->shape();

        // Any integer column will do, and the level is the one there is.
        Category::query()->getConnection()->statement('alter table categories add column views integer default 0');
        $b->refresh();

        $b->parent_id = $a->getKey();
        $b->increment('views');

        static::assertSame($before, $this->shape());
        $this->assertHealthy();

        $b->save();

        static::assertSame('5-6 L2 a', $this->shape()['b']);
        $this->assertHealthy();
    }
}
