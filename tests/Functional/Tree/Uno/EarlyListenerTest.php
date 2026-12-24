<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Exceptions\DeletedNodeHasChildrenException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\EarlyListenerCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Listeners registered in `booting()`, or by a trait named before `UseTree`, are called before those
 * of the package. They have to find the tree as finished as the ones that are called after.
 */
class EarlyListenerTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<EarlyListenerCategory>
     */
    protected static function modelClass(): string
    {
        return EarlyListenerCategory::class;
    }

    protected function tearDown(): void
    {
        EarlyListenerCategory::$listeners = [];

        parent::tearDown();
    }

    #[Test]
    #[Group('K14')]
    #[Group('F58')]
    #[Group('fixes')]
    #[TestWith(['updating'])]
    #[TestWith(['updated'])]
    public function aNodeAddedAheadOfTheMoveIsReckonedWith(string $event): void
    {
        $root = $this->node('root');
        $this->node('a1', $a = $this->node('a', $root));
        $this->node('b1', $b = $this->node('b', $root));

        // It answers with `true`, which keeps `updating` from the listeners after it.
        EarlyListenerCategory::$listeners[$event] = fn() => static::model(['title' => 'extra'])
            ->prependTo($this->fresh($root))
            ->save();

        $this->fresh($b)->prependTo($this->fresh($a))->save();

        static::assertSame(
            [
                'root'  => '1-12 L0 -',
                'a'     => '4-11 L1 root',
                'a1'    => '9-10 L2 a',
                'b'     => '5-8 L2 a',
                'b1'    => '6-7 L3 b',
                'extra' => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    #[Test]
    #[Group('K14')]
    public function aNodeSavedAheadOfItsDeleteHandsItsChildrenOver(): void
    {
        $root = $this->node('root');
        $this->node('a1', $a = $this->node('a', $root));
        $this->node('b', $root);

        EarlyListenerCategory::$listeners['deleting'] = static function (EarlyListenerCategory $node) {
            $node->path = ['bye'];
            $node->save();
        };

        $this->fresh($a)->delete();

        static::assertSame(
            [
                'root' => '1-6 L0 -',
                'a1'   => '2-3 L1 root',
                'b'    => '4-5 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * What a listener does with the node it is given.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function events(): iterable
    {
        foreach (['created', 'updated', 'saved'] as $event) {
            foreach (['save', 'saveQuietly', 'increment', 'up'] as $does) {
                yield "$event, $does" => [
                    $event,
                    $does,
                ];
            }
        }
    }

    private function listen(string $event, string $does): void
    {
        EarlyListenerCategory::$listeners[$event] = static function (EarlyListenerCategory $node) use ($does) {
            $node->path = [$does];

            match ($does) {
                'increment' => $node->increment('lvl', 0),
                default => $node->$does(),
            };
        };
    }

    #[Test]
    #[Group('K14')]
    #[DataProvider('events')]
    public function theFirstRootIsSavedAgain(string $event, string $does): void
    {
        $this->listen($event, $does);

        $root        = $this->node('root');
        $root->title = 'renamed';
        $root->save();

        static::assertSame(['renamed' => '1-2 L0 -'], $this->shape());
    }

    #[Test]
    #[Group('K14')]
    #[DataProvider('events')]
    public function aNodeIsSavedAgainWhereItWasPut(string $event, string $does): void
    {
        $root = $this->node('root');
        $this->node('a1', $a = $this->node('a', $root));
        $this->node('b1', $b = $this->node('b', $root));

        // A new one, a move asked for by name, and one read off the column.
        $this->listen($event, $does);
        static::model(['title' => 'new'])->insertBefore($this->fresh($b))->save();
        $this->listen($event, $does);
        $this->fresh($b)->prependTo($this->fresh($a))->save();
        $this->listen($event, $does);
        $a->refresh()->parent_id = static::model()->newQuery()->where('title', 'new')->value('id');
        $a->save();

        static::assertSame(
            [
                'root' => '1-12 L0 -',
                'a'    => '3-10 L2 new',
                'a1'   => '8-9 L3 a',
                'b'    => '4-7 L3 a',
                'b1'   => '5-6 L4 b',
                'new'  => '2-11 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * The root alone may not go while it has children, with them it may.
     */
    #[Test]
    #[Group('K14')]
    #[Group('F58')]
    #[Group('fixes')]
    public function aBranchSavedAheadOfItsDeleteGoesAsAWhole(): void
    {
        $root = $this->node('root');
        $this->node('a', $root);

        $this->listen('deleting', 'save');
        $this->fresh($root)->deleteWithChildren();

        static::assertSame([], $this->shape());
    }

    #[Test]
    #[Group('K14')]
    #[Group('F58')]
    #[Group('fixes')]
    #[TestWith(['delete'])]
    #[TestWith(['deleteWithChildren'])]
    public function nodesAddedAheadOfTheGapBeingClosedAreReckonedWith(string $delete): void
    {
        $root = $this->node('root');
        $this->node('a', $root);
        $b = $this->node('b', $root);
        $this->node('c', $root);

        EarlyListenerCategory::$listeners['deleted'] = function () use ($root) {
            foreach (['y', 'x'] as $title) {
                static::model(['title' => $title])->prependTo($this->fresh($root))->save();
            }
        };

        $this->fresh($b)->$delete();

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'a'    => '6-7 L1 root',
                'c'    => '8-9 L1 root',
                'y'    => '4-5 L1 root',
                'x'    => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * `saveOrIgnore()` writes past the query builder of the package, which places the row after it.
     */
    #[Test]
    #[Group('K14')]
    public function aRowThatIsPlacedAfterTheInsertIsPlacedBeforeItIsSavedAgain(): void
    {
        $root = $this->node('root');
        $this->node('a', $root);

        $this->listen('created', 'save');
        static::model(['title' => 'new'])->prependTo($this->fresh($root))->saveOrIgnore();

        static::assertSame(
            [
                'root' => '1-6 L0 -',
                'a'    => '4-5 L1 root',
                'new'  => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * Listeners learn from `wasChanged()` what has happened to the node.
     */
    #[Test]
    #[Group('K14')]
    public function theParentIsAmongTheChanges(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);
        $seen = [];

        foreach (['updated', 'saved'] as $event) {
            EarlyListenerCategory::$listeners[$event] = static function (EarlyListenerCategory $node) use (&$seen) {
                $seen[] = $node->getChanges();
            };
        }

        $b->appendTo($a)->save();

        static::assertSame([['parent_id' => $a->getKey()], ['parent_id' => $a->getKey()]], $seen);
        static::assertTrue($b->wasChanged('parent_id'));
    }

    /**
     * `fn($node) => $node->slug = Str::slug($node->title)` answers with a string, and any answer but
     * null keeps the event from the listeners after it. The package's is among them.
     */
    #[Test]
    #[Group('K14')]
    #[Group('F58')]
    #[Group('fixes')]
    #[TestWith(['creating'])]
    #[TestWith(['deleting'])]
    public function aListenerThatAnswersDoesNotKeepThePackageFromItsWork(string $event): void
    {
        $root = $this->node('root');
        $this->node('a', $root);
        $b = $this->node('b', $root);
        $this->node('b1', $b);
        $this->node('c', $root);

        EarlyListenerCategory::$listeners[$event] = static fn() => 'an-answer';

        if ($event === 'creating') {
            static::model(['title' => 'new'])->insertBefore($this->fresh($b))->save();
        }

        EarlyListenerCategory::$listeners[$event] = static fn() => 'an-answer';
        $this->fresh($b)->delete();

        $before = ($event === 'creating') ? 2 : 0;

        static::assertSame(
            [
                'root' => '1-' . (8 + $before) . ' L0 -',
                'a'    => '2-3 L1 root',
                'b1'   => sprintf('%d-%d L1 root', (4 + $before), (5 + $before)),
                'c'    => sprintf('%d-%d L1 root', (6 + $before), (7 + $before)),
                ...(($event === 'creating') ? ['new' => '4-5 L1 root'] : []),
            ],
            $this->shape()
        );
    }

    /**
     * The same for a root with children, which is not to be deleted.
     */
    #[Test]
    #[Group('K14')]
    #[Group('F58')]
    #[Group('fixes')]
    public function aListenerThatAnswersDoesNotLetARootGoFromAboveItsChildren(): void
    {
        $root = $this->node('root');
        $this->node('a', $root);
        $before = $this->shape();

        EarlyListenerCategory::$listeners['deleting'] = static fn() => true;

        try {
            $this->fresh($root)->delete();
            static::fail('The root has a child.');
        } catch (DeletedNodeHasChildrenException) {
        }

        static::assertSame($before, $this->shape());
    }

    /**
     * What docs/ManagingNodes.md warns of. The move is not made, and nothing is broken.
     */
    #[Test]
    public function anAnswerToSavingLeavesTheMoveUndone(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);

        // With nothing else to write, and with something.
        foreach (['b', 'b2'] as $title) {
            EarlyListenerCategory::$listeners['saving'] = static fn() => 'an-answer';
            static::assertTrue($b->fill(['title' => $title])->appendTo($a)->save());
            static::assertSame(
                [
                    'root' => '1-6 L0 -',
                    'a'    => '2-3 L1 root',
                    $title => '4-5 L1 root',
                ],
                $this->shape()
            );
        }

        // A new node is placed all the same.
        EarlyListenerCategory::$listeners['saving'] = static fn() => 'an-answer';
        static::model(['title' => 'new'])->appendTo($a)->save();
        static::assertSame('3-4 L2 a', $this->shape()['new']);
    }

    /**
     * The sibling has changed parents since it was read, and the place is worked out late.
     */
    #[Test]
    #[Group('K14')]
    public function anAnswerToUpdatingDoesNotKeepThePackageFromReadingTheTarget(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);
        $this->node('c', $a);
        $this->fresh($b)->appendTo($this->fresh($a))->save();

        EarlyListenerCategory::$listeners['updating'] = static fn() => 'an-answer';
        $d = $this->node('d', $root);
        $d->fill(['title' => 'd2'])->insertAfter($b)->save();

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'a'    => '2-9 L1 root',
                'b'    => '5-6 L2 a',
                'c'    => '3-4 L2 a',
                'd2'   => '7-8 L2 a',
            ],
            $this->shape()
        );
    }

    /**
     * The move has been made when the listener is called, and is not made once more.
     */
    #[Test]
    #[Group('K14')]
    public function aNodeSavedAgainAfterItsMoveStaysWhereItWasPut(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);

        EarlyListenerCategory::$listeners['updated'] = static function (EarlyListenerCategory $node) use ($a) {
            static::model(['title' => 'x'])->appendTo($a)->save();
            $node->fill(['title' => 'b2'])->save();
        };
        $b->appendTo($a)->save();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'a'    => '2-7 L1 root',
                'b2'   => '3-4 L2 a',
                'x'    => '5-6 L2 a',
            ],
            $this->shape()
        );
    }
}
