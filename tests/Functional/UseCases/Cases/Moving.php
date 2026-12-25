<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Exceptions\UnsavedNodeException;
use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

trait Moving
{
    /**
     * Asks for the place and compares: either the tree the move comes to, or the refusal.
     */
    private function assertMoves(Forest $forest, AbstractModel $node, string $place, AbstractModel $target): void
    {
        $title  = (string)$node->title;
        $beside = str_starts_with($place, 'insert');
        $what   = "$title->$place({$target->title}):";
        $move   = static fn() => $node->$place($target)->forceSave();

        if ($beside && $forest->isRoot($target->title)) {
            $this->assertRefused(UniqueRootException::class, $move, $what);
        } elseif ($beside && $title === $target->title) {
            $move();
            $this->assertForest($forest, "$what there is nowhere to go.");
        } elseif (in_array($target->title, $forest->branch($title), true)) {
            $this->assertRefused(Exception::class, $move, $what);
        } else {
            $after = $forest->move($title, $place, $target->title);

            // Under another parent `save()` is enough; M08 is about the same one.
            $forest->parentOf($title) === $after->parentOf($title)
                ? $move()
                : $node->$place($target)->save();

            $this->assertForest($after, $what);
            static::assertTrue($node->isEqualTo($this->node($title)), "$what the object knows where its row is.");
        }
    }

    #[Test]
    #[Group('M01')]
    public function everyNodeGoesToEveryPlace(): void
    {
        $forest = $this->plant('root(a(a1 a2) b(b1) c)');

        foreach ($forest->titles() as $title) {
            foreach ($forest->titles() as $target) {
                foreach (self::PLACES as $place) {
                    $this->onceOnly(
                        fn() => $this->assertMoves($forest, $this->node($title), $place, $this->node($target))
                    );
                }
            }
        }
    }

    /**
     * Both objects are loaded first, and then somebody else shifts every bound they remember.
     */
    #[Test]
    #[Group('M02')]
    public function everyNodeGoesToEveryPlaceThroughObjectsOutOfDate(): void
    {
        $before = $this->plant('root(a(a1 a2) b(b1) c)');
        $forest = $before->move('z', 'prependTo', 'root');

        foreach ($before->titles() as $title) {
            foreach ($before->titles() as $target) {
                foreach (self::PLACES as $place) {
                    $this->onceOnly(
                        function () use ($forest, $title, $target, $place) {
                            $node = $this->node($title);
                            $to   = $this->node($target);
                            $this->make('z')->prependTo($this->node('root'))->save();

                            $this->assertMoves($forest, $node, $place, $to);
                        }
                    );
                }
            }
        }
    }

    #[Test]
    #[Group('M03')]
    public function aNodeSwapsWithItsSiblings(): void
    {
        $this->plant('root(a(a1) b(b1) c)');
        $node = $this->node('a');

        static::assertTrue($node->down());
        $this->assertForest('root(b(b1) a(a1) c)');

        static::assertTrue($node->down());
        $this->assertForest('root(b(b1) c a(a1))');

        static::assertTrue($node->up());
        $this->assertForest('root(b(b1) a(a1) c)');
    }

    #[Test]
    #[Group('M04')]
    public function thereIsNothingToSwapWithAtTheEdge(): void
    {
        $this->plant('root(a(a1) b)');

        static::assertFalse($this->node('a')->up());
        static::assertFalse($this->node('b')->down());
        static::assertFalse($this->node('a1')->up());
        static::assertFalse($this->node('a1')->down());
        static::assertFalse($this->node('root')->up());
        static::assertFalse($this->node('root')->down());

        $this->assertForest('root(a(a1) b)');
    }

    #[Test]
    #[Group('M05')]
    public function aChangedParentColumnMovesTheNode(): void
    {
        $this->plant('root(a(a1(a11)) b(b1))');

        $node = $this->node('a1');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('b')->getKey());
        $node->save();

        $this->assertForest('root(a b(b1 a1(a11)))');
    }

    #[Test]
    #[Group('M06')]
    public function anAssociatedParentMovesTheNode(): void
    {
        $this->plant('root(a(a1(a11)) b)');

        $node = $this->node('a1');
        $node->parent()->associate($this->node('b'));
        $node->save();

        $this->assertForest('root(a b(a1(a11)))');
    }

    #[Test]
    #[Group('M07')]
    public function aNodeIsRenamedAndMovedInOneSave(): void
    {
        $this->plant('root(a(a1) b)');

        $node = $this->node('a1');
        $node->fill(['title' => 'renamed'])->appendTo($this->node('b'))->save();

        $this->assertForest('root(a b(renamed))');
    }

    #[Test]
    #[Group('M14')]
    public function savingAnotherAttributeMovesNothing(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a1');
        $this->make('z')->prependTo($this->node('root'))->save();

        $node->fill(['title' => 'renamed'])->save();

        $this->assertForest('root(z a(renamed) b)');
    }

    #[Test]
    #[Group('M09')]
    public function oneObjectIsMovedAgainAndAgain(): void
    {
        $this->plant('root(a(a1) b c)');
        $node = $this->node('a');

        $node->appendTo($this->node('b'))->save();
        $this->assertForest('root(b(a(a1)) c)');

        $node->insertAfter($this->node('c'))->save();
        $this->assertForest('root(b c a(a1))');

        static::assertTrue($node->up());
        $node->prependTo($this->node('b'))->save();
        $this->assertForest('root(b(a(a1)) c)');
    }

    #[Test]
    #[Group('M10')]
    #[Group('refused')]
    public function aNodeCanNotGoIntoItsOwnBranch(): void
    {
        $this->plant('root(a(a1(a11)) b)');

        foreach (['a', 'a1', 'a11'] as $target) {
            foreach ($target === 'a' ? ['appendTo', 'prependTo'] : self::PLACES as $place) {
                $this->assertRefused(
                    Exception::class,
                    fn() => $this->node('a')->$place($this->node($target))->save(),
                    "$place($target)"
                );
            }

            $node = $this->node('a');
            $node->setAttribute((string)$node->parentAttribute(), $this->node($target)->getKey());
            $this->assertRefused(Exception::class, static fn() => $node->save(), "parent = $target");
        }
    }

    #[Test]
    #[Group('M11')]
    #[Group('refused')]
    public function aNodeCanNotGoBesideTheRoot(): void
    {
        $this->plant('root(a(a1) b)');

        foreach (['insertBefore', 'insertAfter'] as $place) {
            $this->assertRefused(
                UniqueRootException::class,
                fn() => $this->node('a')->$place($this->node('root'))->save(),
                $place
            );
        }
    }

    #[Test]
    #[Group('M12')]
    #[Group('refused')]
    public function aNodeCanNotGoToATargetThatIsNotThere(): void
    {
        $this->plant('root(a(a1) b)');

        foreach (self::PLACES as $place) {
            $this->assertRefused(
                UnsavedNodeException::class,
                fn() => $this->node('a')->$place($this->make('unsaved'))->save(),
                $place
            );
        }

        $node = $this->node('a1');
        $node->setAttribute((string)$node->parentAttribute(), $this->absentKey());
        $this->assertRefused(NotSupportedException::class, static fn() => $node->save());
    }

    #[Test]
    #[Group('M13')]
    #[Group('refused')]
    public function aNodeWhoseRowIsGoneCanNotBeMoved(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a1');
        $this->node('a1')->deleteWithChildren();

        $this->assertRefused(ModelNotFoundException::class, fn() => $node->appendTo($this->node('b'))->save());
    }

    /**
     * The parent stays, so there is no changed attribute and `save()` has nothing to do.
     */
    #[Test]
    #[Group('M08')]
    public function aPlaceUnderTheSameParentHasToBeForced(): void
    {
        $this->plant('root(a(a1) b c)');

        $this->node('c')->insertBefore($this->node('a'))->save();
        $this->assertForest('root(a(a1) b c)');

        $this->node('c')->insertBefore($this->node('a'))->forceSave();
        $this->assertForest('root(c a(a1) b)');

        $this->node('c')->appendTo($this->node('root'))->forceSave();
        $this->assertForest('root(a(a1) b c)');
    }

    #[Test]
    #[Group('M15')]
    public function nodesAreMovedThroughTheChildrenRelation(): void
    {
        $this->plant('root(a(a1(a11)) b(b1) c)');

        $this->node('c')->children()->saveMany([$this->node('a1'), $this->node('b1')]);

        $this->assertForest('root(a b c(a1(a11) b1))');
    }

    #[Test]
    #[Group('M16')]
    public function anUpdatedOrCreatedNodeIsMovedToItsParent(): void
    {
        $this->plant('root(a(a1(a11)) b(b1))');
        $values = [(string)static::model()->parentAttribute() => $this->node('b')->getKey()];

        static::modelClass()::unguarded(
            static fn() => static::modelClass()::updateOrCreate(['title' => 'a1'], $values)
        );

        $this->assertForest('root(a b(b1 a1(a11)))');
    }
}
