<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Closure;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use Fureev\Trees\Tests\models\v5\WrappedEventsCategory;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * `increment()` writes one column and announces it like a save. Neither may it end the save it comes
 * in the middle of, nor carry out what a save before it was to do and did not.
 */
class CounterTest extends AbstractFunctionalTreeTestCase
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
     * @return array<string, Category> root -> a (-> a1), b (-> b1), c
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $b    = $this->node('b', $root);
        $b1   = $this->node('b1', $b);
        $c    = $this->node('c', $root);

        Schema::table(
            'categories',
            static function (Blueprint $table) {
                $table->integer('views')->default(0);
                $table->integer('likes')->default(0);
            }
        );

        return array_map($this->fresh(...), compact('root', 'a', 'a1', 'b', 'b1', 'c'));
    }

    /**
     * @return array<string, array{Closure(Category): mixed}>
     */
    public static function counters(): array
    {
        return [
            'increment'     => [static fn(Category $node) => $node->increment('views')],
            'decrement'     => [static fn(Category $node) => $node->decrement('views')],
            'incrementEach' => [static fn(Category $node) => $node->incrementEach(['views' => 1])],
            'decrementEach' => [static fn(Category $node) => $node->decrementEach(['views' => 1])],
        ];
    }

    /**
     * @param Closure(Category): mixed $count
     */
    #[Test]
    #[Group('K27')]
    #[DataProvider('counters')]
    public function aCounterRaisedAmidASaveLeavesTheMoveToIt(Closure $count): void
    {
        [
            'a'  => $a,
            'a1' => $a1,
            'b'  => $b,
            'c'  => $c,
        ] = $this->tree();

        Category::saving(
            static function (Category $node) use ($count) {
                if ($node->exists) {
                    $count($node);
                }
            }
        );

        $b->appendTo($a)->save();
        static::assertSame('5-8 L2 a', $this->shape()['b']);

        $c->parent_id = $b->getKey();
        $c->save();
        static::assertSame('8-9 L3 b', $this->shape()['c']);

        $c->insertBefore($a1)->save();
        static::assertSame(
            [
                'root' => '1-12 L0 -',
                'a'    => '2-11 L1 root',
                'a1'   => '5-6 L2 a',
                'b'    => '7-10 L2 a',
                'b1'   => '8-9 L3 b',
                'c'    => '3-4 L2 a',
            ],
            $this->shape()
        );
        static::assertSame(2, abs($this->fresh($c)->views));
    }

    #[Test]
    #[Group('K27')]
    #[Group('F49')]
    #[Group('fixes')]
    public function aCounterDoesNotCarryOutAReorderThatWasCalledOff(): void
    {
        ['b' => $b] = $this->tree();
        $before     = $this->shape();
        $isLocked   = true;
        Category::updating(
            static function () use (&$isLocked) {
                return $isLocked ? false : null;
            }
        );

        static::assertFalse($b->up());

        $isLocked = false;
        $b->increment('views');

        static::assertSame($before, $this->shape());
        static::assertSame(1, $this->fresh($b)->views);
    }

    /**
     * The move was asked for by name, and stays for the next try.
     */
    #[Test]
    #[Group('K27')]
    public function aCounterLeavesTheMoveTheDatabaseRefused(): void
    {
        [
            'a1' => $a1,
            'b'  => $b,
        ] = $this->tree();
        Schema::table('categories', static fn(Blueprint $table) => $table->unique('title'));

        try {
            $b->fill(['title' => 'c'])->insertBefore($a1)->save();
            static::fail('The title is taken.');
        } catch (QueryException) {
        }

        $b->increment('views');
        $b->fill(['title' => 'b'])->save();

        static::assertSame('3-6 L2 a', $this->shape()['b']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K27')]
    public function aCounterHasNothingToDoWithARefusedTarget(): void
    {
        [
            'b'  => $b,
            'b1' => $b1,
        ]       = $this->tree();
        $before = $this->shape();

        try {
            $b->appendTo($b1)->save();
            static::fail('The target is below the node.');
        } catch (Exception) {
        }

        $b->increment('views');

        static::assertSame(1, $this->fresh($b)->views);
        static::assertSame($before, $this->shape());
    }

    /**
     * The counter is a trifle, and the save goes on without it. What the save is about is not.
     */
    #[Test]
    #[Group('K27')]
    #[TestWith([true])]
    #[TestWith([false])]
    public function aCounterThatMayFailLetsNoImpossibleMoveThrough(bool $isByColumn): void
    {
        [
            'b'  => $b,
            'b1' => $b1,
        ]       = $this->tree();
        $before = $this->shape();
        Category::saving(
            static function (Category $node) {
                rescue(static fn() => $node->increment('views'), report: false);
            }
        );

        if ($isByColumn) {
            $b->parent_id = 999;
        } else {
            $b->appendTo($b1);
        }

        try {
            $b->save();
            static::fail('There is no such place.');
        } catch (Exception) {
        }

        static::assertSame($before, $this->shape());
    }

    #[Test]
    #[Group('K27')]
    public function aCounterRaisedByACounterLeavesTheMoveToTheSave(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        Category::saving(
            static function (Category $node) {
                $node->increment('views');
            }
        );
        Category::updated(
            static function (Category $node) {
                if ($node->likes === 0) {
                    $node->increment('likes');
                }
            }
        );

        $b->appendTo($a)->save();

        static::assertSame('5-8 L2 a', $this->shape()['b']);
        static::assertSame([1, 1], [$this->fresh($b)->views, $this->fresh($b)->likes]);
    }

    /**
     * A model may have the events go through a method of its own.
     */
    #[Test]
    #[Group('K27')]
    public function aCounterIsToldFromTheSaveWhateverTheEventsGoThrough(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        WrappedEventsCategory::saving(
            static function (WrappedEventsCategory $node) {
                $node->increment('views');
            }
        );

        WrappedEventsCategory::query()->findOrFail($b->getKey())->appendTo($a)->save();

        static::assertSame('5-8 L2 a', $this->shape()['b']);
        static::assertSame(1, $this->fresh($b)->views);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function worksWithARenamedNode(): array
    {
        return array_map(
            static fn(string $work) => [$work],
            [
                'a counter amid the save' => 'amid',
                'a counter ahead of it'   => 'ahead',
                'as a target'             => 'target',
                'children lifted'         => 'lift',
                'descendants removed'     => 'remove',
            ]
        );
    }

    /**
     * After a counter Eloquent has the new key among the changes, as if it were written.
     */
    #[Test]
    #[Group('K27')]
    #[DataProvider('worksWithARenamedNode')]
    public function aCounterDoesNotWriteTheNewKey(string $work): void
    {
        [
            'a' => $a,
            'b' => $b,
            'c' => $c,
        ] = $this->tree();
        // The children follow the key, as a foreign key with `on update cascade` has it.
        Schema::table(
            'categories',
            static fn(Blueprint $table) => $table
                ->foreign('parent_id')
                ->references('id')
                ->on('categories')
                ->cascadeOnUpdate()
        );

        $b->id = 500;

        if ($work === 'amid') {
            Category::saving(static fn(Category $node) => $node->increment('views') < 0 ? false : null);
        } else {
            $b->increment('views');
        }

        match ($work) {
            'target' => $c->appendTo($b)->save(),
            'lift'   => $b->moveChildrenToParent(),
            'remove' => $b->removeDescendants(),
            default  => $b->appendTo($a)->save(),
        };

        static::assertSame(
            match ($work) {
                'target' => '6-11 L1 root',
                'lift'   => '6-7 L1 root',
                'remove' => '6-7 L1 root',
                default  => '5-8 L2 a',
            },
            $this->shape()['b']
        );
        static::assertSame(($work === 'amid' || $work === 'ahead') ? 500 : 4, $this->keyOf('b'));
        $this->assertHealthy();
    }

    private function keyOf(string $title): int
    {
        return (int)static::model()->newQueryWithoutScopes()->where('title', $title)->value('id');
    }

    /**
     * The row names the same parent before and after, so the counter can not tell from it.
     */
    #[Test]
    #[Group('K27')]
    public function aCounterDoesNotCarryOutAReorderThatIsCalledOffAfterIt(): void
    {
        $b      = $this->tree()['b'];
        $before = $this->shape();

        Category::updating(
            static function (Category $node) {
                static $isCounted = false;

                if ($isCounted) {
                    return null;
                }

                $isCounted = true;
                $node->increment('views');

                return false;
            }
        );

        $b->up();

        static::assertSame($before, $this->shape());
        static::assertSame(1, $this->fresh($b)->views);
    }
}
