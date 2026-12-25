<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Exceptions\DeletedNodeHasChildrenException;
use Fureev\Trees\Exceptions\DeleteRootException;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * For the models that keep the row. A trashed node is written as `~a`.
 */
trait SoftDeletes
{
    #[Test]
    #[Group('R01')]
    public function aTrashedNodeKeepsItsPlaceAndItsChildren(): void
    {
        $this->plant('root(a(a1) b)');

        $node = $this->node('a');
        $node->delete();

        $this->assertForest('root(~a(a1) b)');
        static::assertTrue($node->trashed());
        static::assertSame(['a1', 'b'], $this->titles($this->node('root')->descendants()->get()));
    }

    #[Test]
    #[Group('R02')]
    public function aBranchIsTrashedAsAWhole(): void
    {
        $this->plant('root(a(a1(a11)) b)');

        $node = $this->node('a');
        $node->deleteWithChildren(false);

        $this->assertForest('root(~a(~a1(~a11)) b)');
        static::assertTrue($node->trashed());
    }

    #[Test]
    #[Group('R03')]
    public function aBranchIsTrashedAndTheNodeStays(): void
    {
        $this->plant('root(a(a1(a11)) b)');

        $this->node('a')->removeDescendants();

        $this->assertForest('root(a(~a1(~a11)) b)');
    }

    #[Test]
    #[Group('R04')]
    public function aTrashedNodeIsRestoredAlone(): void
    {
        $this->plant('root(a(a1(a11)) b)');
        $this->node('a')->deleteWithChildren(false);

        $node = $this->node('a1');
        $node->restore();

        $this->assertForest('root(~a(a1(~a11)) b)');
        static::assertFalse($node->trashed());
    }

    #[Test]
    #[Group('R05')]
    public function aTrashedNodeIsRestoredWithItsParents(): void
    {
        $this->plant('root(a(a1(a11 a12)) b)');
        $this->node('a')->deleteWithChildren(false);

        $node = $this->node('a11');
        $node->restoreWithParents();

        $this->assertForest('root(a(a1(a11 ~a12)) b)');
        static::assertFalse($node->trashed());

        // By where it is, not by where it was when it was read.
        $this->node('a')->deleteWithChildren(false);
        $node = $this->node('a12');
        $this->make('c')->prependTo($this->node('root'))->save();
        $this->make('d')->prependTo($this->node('root'))->save();
        $node->restoreWithParents();
        $this->assertForest('root(d c a(a1(~a11 a12)) b)');
    }

    #[Test]
    #[Group('R06')]
    public function aTrashedNodeIsRestoredWithItsBranch(): void
    {
        $this->plant('root(a(a1(a11)) b)');
        $this->node('a')->deleteWithChildren(false);

        $node = $this->node('a1');
        $node->restoreWithDescendants();

        $this->assertForest('root(~a(a1(a11)) b)');
        static::assertFalse($node->trashed());
    }

    #[Test]
    #[Group('R07')]
    public function onlyWhatWasTrashedSinceIsRestored(): void
    {
        $this->plant('root(a(a1 a2) b)');

        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'), fn() => $this->node('a1')->delete());
        $this->travelTo(
            Carbon::parse('2026-02-01 10:00:00'),
            fn() => $this->node('a')->deleteWithChildren(false)
        );
        $this->assertForest('root(~a(~a1 ~a2) b)');

        $this->node('a')->restoreWithDescendants('2026-02-01 00:00:00');

        $this->assertForest('root(a(~a1 a2) b)');

        // Upwards as well.
        $this->plantMore('b', 'b1', 'b11');
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00'), fn() => $this->node('b')->delete());
        $this->travelTo(Carbon::parse('2026-04-01 10:00:00'), fn() => $this->node('b1')->deleteWithChildren(false));

        $this->node('b11')->restoreWithParents('2026-04-01 00:00:00');
        $this->assertForest('root(a(~a1 a2) ~b(b1(b11)))');
    }

    /**
     * A chain below a node that is there.
     */
    private function plantMore(string $under, string ...$titles): void
    {
        foreach ($titles as $title) {
            $this->make($title)->appendTo($this->node($under))->save();
            $under = $title;
        }
    }

    /**
     * What was in the trash already keeps the moment it got there, so it is not taken for a part of
     * what was trashed later.
     */
    #[Test]
    #[Group('R18')]
    #[Group('F53')]
    #[Group('fixes')]
    public function aNodeTrashedEarlierKeepsItsDateWhenTheRestFollows(): void
    {
        foreach (['removeDescendants', 'deleteWithChildren'] as $delete) {
            $this->onceOnly(
                function () use ($delete) {
                    $this->plant('root(a(a1 a2) b)');
                    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'), fn() => $this->node('a1')->delete());
                    $this->travelTo(Carbon::parse('2026-02-01 10:00:00'), fn() => $this->node('a')->$delete(false));

                    $this->node('a')->restoreWithDescendants('2026-02-01 00:00:00');

                    $this->assertForest('root(a(~a1 a2) b)', $delete);
                }
            );
        }
    }

    /**
     * A refused purge is over. The plain delete after it is a plain delete.
     */
    #[Test]
    #[Group('R19')]
    #[Group('F54')]
    #[Group('fixes')]
    public function aDeleteAfterARefusedPurgeGoesToTheTrash(): void
    {
        $this->plant('root(a)');
        $root = $this->node('root');

        $this->assertRefused(DeletedNodeHasChildrenException::class, fn() => $root->forceDelete());
        static::assertFalse($root->isForceDeleting());
    }

    #[Test]
    #[Group('R08')]
    public function aTreeThatChangedMeanwhileTakesTheNodeBackWhereItWas(): void
    {
        $this->plant('root(a(a1) b(b1) c)');
        $trashed = $this->node('b');
        $trashed->deleteWithChildren(false);

        $this->make('new')->prependTo($this->node('root'))->save();
        $this->node('c')->insertBefore($this->node('a'))->forceSave();
        $this->node('a1')->deleteWithChildren();
        $this->assertForest('root(new c a ~b(~b1))');

        $trashed->restoreWithDescendants();

        $this->assertForest('root(new c a b(b1))');
    }

    #[Test]
    #[Group('R09')]
    public function aBranchIsMovedWithTheTrashedNodesInIt(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $this->node('a1')->delete();

        $this->node('a')->appendTo($this->node('b'))->save();

        $this->assertForest('root(b(a(~a1 a2)))');
    }

    #[Test]
    #[Group('R10')]
    public function aNodeSwapsWithTheNextLivingSibling(): void
    {
        $this->plant('root(a b c)');
        $this->node('b')->delete();

        static::assertTrue($this->node('a')->down());
        $this->assertForest('root(~b c a)');

        static::assertTrue($this->node('a')->up());
        $this->assertForest('root(~b a c)');
        static::assertFalse($this->node('a')->up());
    }

    #[Test]
    #[Group('R11')]
    #[Group('F25')]
    #[Group('fixes')]
    public function aPurgedNodeHandsAllItsChildrenToItsParent(): void
    {
        $this->plant('root(a(a1 a2) b(b1(b11)) c(c1))');
        $this->node('a1')->delete();
        $this->node('b1')->delete();
        $this->node('c1')->delete();

        $this->node('a')->forceDelete();
        $this->assertForest('root(~a1 a2 b(~b1(b11)) c(~c1))');

        $this->node('b1')->forceDelete();
        $this->assertForest('root(~a1 a2 b(b11) c(~c1))');

        // Nothing but a trashed child in it, which looks like a leaf to whoever counts the living.
        $this->node('c')->forceDelete();
        $this->assertForest('root(~a1 a2 b(b11) ~c1)');
    }

    #[Test]
    #[Group('R12')]
    public function aBranchIsPurgedWithTheTrashedNodesInIt(): void
    {
        $this->plant('root(a(a1(a11) a2) b)');
        $this->node('a1')->delete();

        $this->node('a')->deleteWithChildren();

        $this->assertForest('root(b)');
    }

    #[Test]
    #[Group('R13')]
    #[Group('refused')]
    public function aLivingRootIsNotPurgedFromAboveItsTrashedChildren(): void
    {
        $this->plant('root(a)');
        $this->node('a')->delete();

        $this->assertRefused(
            static::model()->isMulti() ? Exception::class : DeleteRootException::class,
            fn() => $this->node('root')->forceDelete()
        );
    }

    #[Test]
    #[Group('R14')]
    public function trashedRelativesAreReadOnRequest(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $this->node('a')->delete();
        $this->node('a1')->delete();

        static::assertSame(['a2'], $this->titles($this->node('a')->children));
        static::assertSame(['a1', 'a2'], $this->titles($this->node('a')->childrenWithTrashed));
        static::assertNull($this->node('a2')->parent);
        static::assertSame('a', $this->node('a2')->parentWithTrashed?->title);
        static::assertSame(['a1', 'a2'], $this->titles($this->node('a')->descendants()->withTrashed()->get()));
        static::assertSame(['root'], $this->titles($this->node('a2')->ancestors));
        static::assertSame(['root', 'a'], $this->titles($this->node('a2')->ancestors()->withTrashed()->get()));
    }

    /**
     * As `model:prune` does it. A single tree keeps its root to the last.
     */
    #[Test]
    #[Group('R15')]
    public function aTrashedTreeIsPurgedNodeByNode(): void
    {
        $this->plant('root(a(a1) b)');
        $this->node('root')->deleteWithChildren(false);
        $this->assertForest('~root(~a(~a1) ~b)');

        static::model()->newQuery()->onlyTrashed()->get()
            ->reject(static fn(AbstractModel $node) => $node->isRoot() && !$node->isMulti())
            ->each(static fn(AbstractModel $node) => $node->forceDelete());

        if (!static::model()->isMulti()) {
            $this->assertForest('~root');
            $this->assertRefused(DeleteRootException::class, fn() => $this->node('root')->forceDelete());
            $this->node('root')->deleteWithChildren();
        }

        $this->assertForest('');
    }

    #[Test]
    #[Group('R16')]
    public function aBranchInTheTrashIsStillPartOfTheTree(): void
    {
        $this->plant('root(a(a1) b)');
        $this->node('a')->deleteWithChildren(false);

        $this->make('new')->appendTo($this->node('a'))->save();
        $this->node('b')->insertBefore($this->node('a1'))->save();
        $this->assertForest('root(~a(b ~a1 new))');

        $node = $this->node('new');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('a1')->getKey());
        $node->save();
        $this->assertForest('root(~a(b ~a1(new)))');
        $node->appendTo($this->node('a'))->save();

        $this->node('a1')->restoreWithParents();
        $this->assertForest('root(a(b a1 new))');
    }

    #[Test]
    #[Group('R17')]
    public function aRestoreAListenerRefusedLeavesTheNodeInTheTrash(): void
    {
        $this->plant('root(a(a1) b)');
        $this->node('a')->deleteWithChildren(false);
        static::modelClass()::restoring(static fn() => false);

        static::assertFalse($this->node('a')->restore());
        static::assertFalse($this->node('a1')->restoreWithParents());
        static::assertFalse($this->node('a')->restoreWithDescendants());

        $this->assertForest('root(~a(~a1) b)');
    }

    #[Test]
    #[Group('R20')]
    public function theNeighbourOfATrashedNode(): void
    {
        $this->plant('root(a b c d)');
        $this->node('b')->delete();
        $this->node('c')->delete();
        $a = $this->node('a');
        $d = $this->node('d');

        // The one that borders the node, seen or not, whatever the order of the words.
        static::assertNull($a->nextSibling()->first());
        static::assertNull($d->prevSibling()->first());
        static::assertSame('b', $a->nextSibling()->withTrashed()->first()?->title);
        static::assertSame('b', $a->withTrashed()->nextSibling()->first()?->title);
        static::assertSame('c', $d->prevSibling()->withTrashed()->first()?->title);

        // The closest of those that can be seen.
        static::assertSame('d', $a->nextSiblings()->defaultOrder()->first()?->title);
        static::assertSame('a', $d->prevSiblings()->defaultOrder(SORT_DESC)->first()?->title);
        static::assertNull($a->prevSiblings()->defaultOrder(SORT_DESC)->first());
        static::assertNull($d->nextSiblings()->defaultOrder()->first());
    }
}
