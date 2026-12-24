<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Closure;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * Listeners of the application's own. They are registered the way an observer is, after those of
 * the package, and Eloquent lets each of them call the write off.
 */
trait Listening
{
    /**
     * @param Closure(AbstractModel): mixed $listener not asked about the nodes it writes itself
     */
    private function listen(string $event, Closure $listener): void
    {
        $isBusy = false;

        static::modelClass()::$event(
            static function (AbstractModel $node) use ($listener, &$isBusy) {
                if ($isBusy) {
                    return null;
                }

                $isBusy = true;

                try {
                    return $listener($node);
                } finally {
                    $isBusy = false;
                }
            }
        );
    }

    /**
     * @return Closure(): void what makes the listener agree
     */
    private function refuse(string $event): Closure
    {
        $isRefused = true;
        $this->listen(
            $event,
            static function () use (&$isRefused) {
                return $isRefused ? false : null;
            }
        );

        return static function () use (&$isRefused): void {
            $isRefused = false;
        };
    }

    #[Test]
    #[Group('E01')]
    #[Group('F42')]
    #[Group('fixes')]
    public function aNewNodeCalledOffLeavesNoTrace(): void
    {
        $this->plant('root(a b)');
        $agree = $this->refuse('creating');
        $node  = $this->make('new')->appendTo($this->node('a'));

        static::assertFalse($node->save());
        $this->assertForest('root(a b)');

        $agree();
        static::assertTrue($node->save());
        $this->assertForest('root(a(new) b)');
    }

    #[Test]
    #[Group('E02')]
    public function aMoveCalledOffLeavesTheTreeAlone(): void
    {
        $this->plant('root(a(a1) b)');
        $agree = $this->refuse('updating');
        $node  = $this->node('a1');

        static::assertFalse($node->appendTo($this->node('b'))->save());
        $this->assertForest('root(a(a1) b)');

        $agree();
        $node->save();
        $this->assertForest('root(a b(a1))');
    }

    #[Test]
    #[Group('E03')]
    #[Group('F43')]
    #[Group('fixes')]
    public function aDeleteCalledOffLeavesTheChildrenWhereTheyAre(): void
    {
        $this->plant('root(a(a1(a11)) b)');
        $agree = $this->refuse('deleting');
        $node  = $this->node('a');

        foreach (['delete', 'forceDelete', 'deleteWithChildren'] as $delete) {
            static::assertFalse($node->$delete(), $delete);
            $this->assertForest('root(a(a1(a11)) b)', $delete);
        }

        $agree();
        $node->deleteWithChildren();
        $this->assertForest('root(b)');
    }

    /**
     * The object that was told no lives on, and is saved for other reasons.
     */
    #[Test]
    #[Group('E15')]
    #[Group('F43')]
    #[Group('fixes')]
    public function aNodeWhoseDeleteWasCalledOffKeepsItsChildrenWhenItIsSaved(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $this->refuse('deleting');
        $node = $this->node('a');

        foreach (['save', 'saveQuietly'] as $save) {
            foreach (['forceDelete', 'deleteWithChildren'] as $delete) {
                static::assertFalse($node->$delete());

                $node->path = [
                    $save,
                    $delete,
                ];
                static::assertTrue($node->$save());
                $this->assertForest('root(a(a1 a2) b)', "$delete, $save");
            }
        }
    }

    #[Test]
    #[Group('E04')]
    #[Group('F42')]
    #[Group('fixes')]
    public function aListenerThatThrowsLeavesTheTreeAlone(): void
    {
        $this->plant('root(a(a1) b)');

        foreach (['creating', 'updating', 'deleting'] as $event) {
            $this->listen($event, static fn() => throw new RuntimeException('Not today.'));
        }

        $this->assertRefused(RuntimeException::class, fn() => $this->make('new')->appendTo($this->node('a'))->save());
        $this->assertRefused(
            RuntimeException::class,
            fn() => $this->node('a1')->appendTo($this->node('b'))->save()
        );
        $this->assertRefused(RuntimeException::class, fn() => $this->node('a')->delete());
        $this->assertRefused(RuntimeException::class, fn() => $this->node('a')->deleteWithChildren());
    }

    /**
     * The children are gone by the time the branch is deleted, and its old bounds reach over `b`.
     */
    #[Test]
    #[Group('E05')]
    #[Group('F44')]
    #[Group('fixes')]
    public function aListenerThatDeletesTheChildrenSparesTheNeighbours(): void
    {
        $this->plant('root(a(a1 a2(a21)) b(b1) c)');
        static::modelClass()::deleting(
            static function (AbstractModel $node) {
                $node->children()->get()->each(static fn(AbstractModel $child) => $child->deleteWithChildren());
            }
        );

        $this->node('a')->deleteWithChildren();
        $this->assertForest('root(b(b1) c)');
    }

    #[Test]
    #[Group('E06')]
    #[Group('F45')]
    #[Group('fixes')]
    public function aListenerMayAddANodeWhileAnotherIsAdded(): void
    {
        $this->plant('root(a(a1) b)');
        $this->listen('creating', fn() => $this->make('extra')->prependTo($this->node('root'))->save());

        $this->make('new')->appendTo($this->node('a'))->save();

        $this->assertForest('root(extra a(a1 new) b)');
    }

    #[Test]
    #[Group('E06')]
    #[Group('F45')]
    #[Group('fixes')]
    public function aListenerMayMoveTheNodeAnotherIsAddedBeside(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $beside = $this->node('a1');
        $this->listen('creating', fn() => $this->node('a1')->appendTo($this->node('b'))->save());

        $this->make('new')->insertAfter($beside)->save();

        $this->assertForest('root(a(a2) b(a1 new))');
    }

    #[Test]
    #[Group('E07')]
    #[Group('F45')]
    #[Group('fixes')]
    public function aListenerMayAddANodeWhileAnotherIsMoved(): void
    {
        $this->plant('root(a(a1) b(b1(b11)))');
        $this->listen('updating', fn() => $this->make('extra')->prependTo($this->node('root'))->save());

        $this->node('b1')->prependTo($this->node('a'))->save();

        $this->assertForest('root(extra a(b1(b11) a1) b)');
    }

    #[Test]
    #[Group('E08')]
    public function aListenerMayAddANodeWhileAnotherIsDeleted(): void
    {
        $this->plant('root(a(a1) b(b1))');
        $this->listen('deleting', fn() => $this->make('extra')->prependTo($this->node('root'))->save());

        $this->node('a1')->forceDelete();

        $this->assertForest('root(extra a b(b1))');
    }

    #[Test]
    #[Group('E08')]
    #[Group('F45')]
    #[Group('fixes')]
    public function aListenerMayGiveTheNodeAChildWhileItIsDeleted(): void
    {
        $this->plant('root(a b)');
        $this->listen('deleting', fn() => $this->make('late')->appendTo($this->node('a'))->save());

        $this->node('a')->forceDelete();

        $this->assertForest('root(late b)');
    }

    /**
     * A slug made of the key, a counter: the second save finds a node that has its place.
     */
    #[Test]
    #[Group('E12')]
    public function aListenerThatSavesTheNodeAgainLeavesItWhereItWasPut(): void
    {
        $during = 'created';

        foreach (['created', 'saved'] as $event) {
            $this->listen(
                $event,
                static function (AbstractModel $node) use ($event, &$during) {
                    if ($event === $during) {
                        $node->path = [
                            $event,
                            $node->getKey(),
                        ];
                        $node->save();
                        $node->increment((string)$node->levelAttribute(), 0);
                    }
                }
            );
        }

        $this->plant('root(a(a1) b)');

        foreach (['created', 'saved'] as $during) {
            $this->onceOnly(
                function () {
                    static::assertTrue($this->make('new')->prependTo($this->node('root'))->save());
                    $this->assertForest('root(new a(a1) b)');

                    $this->make('newer')->insertBefore($this->node('b'))->save();
                    $this->assertForest('root(new a(a1) newer b)');

                    $this->node('b')->prependTo($this->node('a'))->save();
                    $this->assertForest('root(new a(b a1) newer)');

                    $node = $this->node('new');
                    $node->setAttribute((string)$node->parentAttribute(), $this->node('a')->getKey());
                    $node->save();
                    $this->assertForest('root(a(b a1 new) newer)');
                }
            );
        }
    }

    /**
     * What one did before a changed parent moved the node by itself.
     */
    #[Test]
    #[Group('E12')]
    public function aListenerMayPlaceTheNodeThatHasJustChangedParents(): void
    {
        $this->plant('root(a(a1) b)');
        $this->listen(
            'saved',
            fn(AbstractModel $node) => $node
                ->prependTo(static::model()->newQuery()->findOrFail($node->parentValue()))
                ->save()
        );

        $node = $this->node('b');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('a')->getKey());
        $node->save();

        $this->assertForest('root(a(b a1))');
    }

    /**
     * Who deleted it, and when.
     */
    #[Test]
    #[Group('E13')]
    public function aListenerMaySaveTheNodeThatIsBeingDeleted(): void
    {
        $this->plant('root(a(a1(a11) a2) b(b1) c)');
        static::modelClass()::deleting(
            static function (AbstractModel $node) {
                $node->path = ['deleted' => 'by me'];
                $node->save();
            }
        );

        $this->node('a')->forceDelete();
        $this->assertForest('root(a1(a11) a2 b(b1) c)');

        $this->node('b')->deleteWithChildren();
        $this->assertForest('root(a1(a11) a2 c)');
    }

    /**
     * The listener comes after the package has looked at the parent column, and has the last word.
     */
    #[Test]
    #[Group('E14')]
    #[Group('F48')]
    #[Group('fixes')]
    public function aListenerMayChooseTheParent(): void
    {
        $this->plant('root(a(a1(a11)) b)');
        $chosen = $this->node('b')->getKey();

        foreach (['creating', 'updating'] as $event) {
            $this->listen(
                $event,
                static function (AbstractModel $node) use (&$chosen) {
                    $node->setAttribute((string)$node->parentAttribute(), $chosen);
                }
            );
        }

        $this->make('new')->prependTo($this->node('a'))->save();
        $this->assertForest('root(a(a1(a11)) b(new))');

        $node       = $this->node('a1');
        $node->path = ['touched'];
        $node->save();
        $this->assertForest('root(a b(new a1(a11)))');

        $this->node('new')->appendTo($this->node('a'))->forceSave();
        $this->assertForest('root(a b(new a1(a11)))');

        $chosen = $this->absentKey();
        $this->assertRefused(
            NotSupportedException::class,
            fn() => $this->make('newer')->appendTo($this->node('a'))->save()
        );
        $this->assertRefused(NotSupportedException::class, fn() => $this->node('a')->fill(['title' => 'x'])->save());
    }

    /**
     * `increment()` writes the counter alone, whatever the save before it had in mind.
     */
    #[Test]
    #[Group('E16')]
    #[Group('F49')]
    #[Group('fixes')]
    public function anIncrementAfterARefusedMoveMovesNothing(): void
    {
        $this->plant('root(a(a1) b)');
        $counter = (string)static::model()->levelAttribute();
        $agree   = $this->refuse('updating');

        $placed = $this->node('a1');
        $filled = $this->node('a1');
        $filled->setAttribute((string)$filled->parentAttribute(), $this->node('b')->getKey());

        static::assertFalse($placed->appendTo($this->node('b'))->save());
        static::assertFalse($filled->save());

        $agree();

        foreach ([$filled, $placed] as $node) {
            $node->increment($counter, 0);
            $this->assertForest('root(a(a1) b)');
        }

        $placed->save();
        $this->assertForest('root(a b(a1))');

        // And after one that went through. The move waits for a save.
        $placed->appendTo($this->node('a'))->increment($counter, 0);
        $this->assertForest('root(a b(a1))');
        $placed->save();
        $this->assertForest('root(a(a1) b)');
    }

    #[Test]
    #[Group('E09')]
    #[Group('F46')]
    #[Group('fixes')]
    public function aNodeTheDatabaseIgnoredLeavesNoRoom(): void
    {
        $this->plant('root(a b)');
        static::model()->getConnection()->getSchemaBuilder()->table(
            static::model()->getTable(),
            static fn(Blueprint $table) => $table->unique('title')
        );

        static::assertFalse($this->make('b')->appendTo($this->node('a'))->saveOrIgnore());
        $this->assertForest('root(a b)');

        static::assertTrue($this->make('new')->appendTo($this->node('a'))->saveOrIgnore());
        $this->assertForest('root(a(new) b)');

        $this->listen('creating', fn() => $this->make('extra')->prependTo($this->node('root'))->save());
        static::assertTrue($this->make('newer')->appendTo($this->node('a'))->saveOrIgnore());
        $this->assertForest('root(extra a(new newer) b)');
    }

    #[Test]
    #[Group('E10')]
    public function aTransactionTakesEveryWriteBack(): void
    {
        $this->plant('root(a(a1) b)');
        $moved = $this->node('a1');

        $this->onceOnly(fn() => $this->make('new')->appendTo($this->node('a'))->save());
        $this->assertForest('root(a(a1) b)');

        $this->onceOnly(fn() => $this->node('a')->deleteWithChildren());
        $this->assertForest('root(a(a1) b)');

        $this->onceOnly(fn() => $moved->appendTo($this->node('b'))->save());
        $this->assertForest('root(a(a1) b)');

        // The object still believes it has moved. The next move goes by the row.
        $moved->insertAfter($this->node('a'))->save();
        $this->assertForest('root(a a1 b)');
    }

    /**
     * Without a transaction the room would stay: the package opens none of its own.
     */
    #[Test]
    #[Group('E11')]
    public function aNodeTheDatabaseRefusedIsTakenBackWithTheTransaction(): void
    {
        $this->plant('root(a b)');
        static::model()->getConnection()->getSchemaBuilder()->table(
            static::model()->getTable(),
            static fn(Blueprint $table) => $table->unique('title')
        );

        $this->assertRefused(
            UniqueConstraintViolationException::class,
            fn() => $this->make('b')->appendTo($this->node('a'))->saveOrFail()
        );
        $this->assertForest('root(a b)');
    }
}
