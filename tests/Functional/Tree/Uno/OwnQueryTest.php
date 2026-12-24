<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\ArchivedCategory;
use PHPUnit\Framework\Attributes\Test;

/**
 * The package does its part of a save around the statement for the row of the node. An application
 * may send statements of its own through a query of the same node, and those are none of its business,
 * whatever state a save or a delete that was called off has left the node in.
 */
class OwnQueryTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<ArchivedCategory>
     */
    protected static function modelClass(): string
    {
        return ArchivedCategory::class;
    }

    /**
     * @return array<string, ArchivedCategory> root -> a (-> a1), b
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $b    = $this->node('b', $root);

        return array_map(fn(ArchivedCategory $node) => $this->fresh($node), compact('root', 'a', 'a1', 'b'));
    }

    /**
     * Call off whatever is announced, until the function returned is called.
     */
    private function refuse(string $event): callable
    {
        $isRefused = true;
        ArchivedCategory::$event(
            static function () use (&$isRefused) {
                return $isRefused ? false : null;
            }
        );

        return static function () use (&$isRefused) {
            $isRefused = false;
        };
    }

    #[Test]
    public function anUpdateAfterARefusedMoveMovesNothing(): void
    {
        $nodes  = $this->tree();
        $before = $this->shape();
        $agree  = $this->refuse('updating');
        $node   = $nodes['a1'];

        static::assertFalse($node->appendTo($nodes['b'])->save());
        $agree();

        $updated = $node->newModelQuery()->where('id', '=', $node->getKey())->update(['title' => 'a1']);

        static::assertSame(1, $updated);
        static::assertSame($before, $this->shape());
    }

    /**
     * A quiet save writes the columns, and the tree waits for `fixTree()`, see docs/Limitations.md.
     */
    #[Test]
    public function aQuietSaveAfterARefusedMoveMovesNoBounds(): void
    {
        $nodes  = $this->tree();
        $before = $this->shape();
        $agree  = $this->refuse('updating');

        static::assertFalse($nodes['a1']->appendTo($nodes['b'])->save());
        $agree();
        $nodes['a1']->saveQuietly();

        static::assertSame([...$before, 'a1' => '3-4 L2 b'], $this->shape());
    }

    #[Test]
    public function aNodeTrashedAfterARefusedMoveStaysWhereItIs(): void
    {
        $nodes  = $this->tree();
        $before = $this->shape();
        $agree  = $this->refuse('updating');

        static::assertFalse($nodes['a1']->appendTo($nodes['b'])->save());
        $agree();
        $nodes['a1']->delete();

        static::assertSame([...$before, 'a1' => $before['a1'] . ' trashed'], $this->shape());
    }

    /**
     * The same among its siblings, where the parent does not tell the refused place from the present one.
     */
    #[Test]
    public function aNodeTrashedAfterARefusedReorderingStaysWhereItIs(): void
    {
        $nodes  = $this->tree();
        $before = $this->shape();
        $agree  = $this->refuse('updating');

        static::assertFalse($nodes['b']->fill(['title' => 'b2'])->insertBefore($nodes['a'])->save());
        $agree();
        $nodes['b']->delete();

        static::assertSame([...$before, 'b' => $before['b'] . ' trashed'], $this->shape());
    }

    /**
     * A listener that passes the changes on to other rows writes the very values the save does.
     */
    #[Test]
    public function aListenerMayPassTheChangesOnToOtherRows(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        ArchivedCategory::updating(
            static function (ArchivedCategory $node) {
                $node->newQuery()->where('title', 'nobody')->update($node->getDirty());
            }
        );

        $a->appendTo($b)->save();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'a'    => '3-6 L2 b',
                'a1'   => '4-5 L3 a',
                'b'    => '2-7 L1 root',
            ],
            $this->shape()
        );
    }

    #[Test]
    public function aDeleteThatIsNotForTheNodeMovesNoChildren(): void
    {
        ['a' => $a] = $this->tree();
        $before     = $this->shape();
        $query      = static fn() => $a->newQuery()->where('id', '=', $a->getKey());

        // Finds nothing, because of the condition added to it.
        static::assertSame(0, $query()->where('title', 'someone else')->forceDelete());
        static::assertSame($before, $this->shape());

        // Marks the row, and a trashed node keeps its children.
        static::assertSame(1, $query()->delete());
        static::assertSame([...$before, 'a' => $before['a'] . ' trashed'], $this->shape());
    }

    #[Test]
    public function aListenerMayDeleteOtherRowsThroughAQueryOfTheNode(): void
    {
        ['a' => $a] = $this->tree();
        ArchivedCategory::deleting(
            static function (ArchivedCategory $node) {
                $node->newModelQuery()->where('title', 'nobody')->forceDelete();
            }
        );

        $a->forceDelete();

        static::assertSame(
            [
                'root' => '1-6 L0 -',
                'a1'   => '2-3 L1 root',
                'b'    => '4-5 L1 root',
            ],
            $this->shape()
        );
    }

    #[Test]
    public function aListenerMayInsertNothingThroughAQueryOfTheNode(): void
    {
        ['root' => $root] = $this->tree();
        ArchivedCategory::creating(
            static function (ArchivedCategory $node) {
                $node->newModelQuery()->insert([]);
            }
        );

        static::model(['title' => 'new'])->prependTo($root)->save();

        static::assertSame('2-3 L1 root', $this->shape()['new']);
        $this->assertHealthy();
    }
}
