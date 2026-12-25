<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Closure;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\OwnStatementsCategory;
use Fureev\Trees\Tests\models\v5\VersionedCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The package does its part around the statement for the row of the node. A model that writes the
 * row in a way of its own must not lose it.
 */
class OwnStatementsTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<OwnStatementsCategory>
     */
    protected static function modelClass(): string
    {
        return OwnStatementsCategory::class;
    }

    protected function tearDown(): void
    {
        OwnStatementsCategory::$update = null;
        OwnStatementsCategory::$delete = null;

        parent::tearDown();
    }

    /**
     * @return array<string, OwnStatementsCategory> root -> a (-> a1), b (-> b1)
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $b    = $this->node('b', $root);
        $b1   = $this->node('b1', $b);

        return array_map(
            fn(OwnStatementsCategory $node) => $this->fresh($node),
            compact('root', 'a', 'a1', 'b', 'b1')
        );
    }

    /**
     * @return array<string, array{Closure(Builder<OwnStatementsCategory>, array<string, mixed>): mixed}>
     */
    public static function updates(): array
    {
        return [
            'a value on top'       => [
                static fn(Builder $query, array $dirty) => $query->update([...$dirty, 'path' => 'seen']),
            ],
            'in another order'     => [
                static fn(Builder $query, array $dirty) => $query->update(array_reverse($dirty)),
            ],
            'past the builder'     => [
                static fn(Builder $query, array $dirty) => $query->toBase()->update($dirty),
            ],
            'through the table'    => [
                static fn(Builder $query, array $dirty) => $query->getConnection()
                    ->table('categories')
                    ->where('id', $query->getModel()->getKey())
                    ->update($dirty),
            ],
            'one column at a time' => [
                static function (Builder $query, array $dirty) {
                    foreach ($dirty as $column => $value) {
                        (clone $query)->update([$column => $value]);
                    }
                },
            ],
        ];
    }

    #[Test]
    #[Group('K13')]
    #[DataProvider('updates')]
    public function aMoveWrittenByTheModelItselfIsMade(Closure $update): void
    {
        [
            'a'  => $a,
            'b'  => $b,
            'b1' => $b1,
        ] = $this->tree();

        OwnStatementsCategory::$update = $update;
        $b->fill(['title' => 'B'])->appendTo($a)->save();

        $moved = [
            'root' => '1-10 L0 -',
            'a'    => '2-9 L1 root',
            'a1'   => '3-4 L2 a',
            'B'    => '5-8 L2 a',
            'b1'   => '6-7 L3 B',
        ];
        static::assertSame($moved, $this->shape());
        static::assertSame([5, 8], [$b->leftValue(), $b->rightValue()]);
        static::assertTrue($b->wasChanged('parent_id'));

        // The next save has nothing left to do.
        $b->fill(['title' => 'B'])->save();
        $b1->fill(['title' => 'b1'])->save();
        static::assertSame($moved, $this->shape());
    }

    /**
     * The row names the same parent before and after, and only the bounds can tell the new place.
     */
    #[Test]
    #[Group('K13')]
    #[DataProvider('updates')]
    public function anOrderWrittenByTheModelItselfIsKept(Closure $update): void
    {
        [
            'root' => $root,
            'a'    => $a,
        ] = $this->tree();

        OwnStatementsCategory::$update = $update;
        $a->fill(['title' => 'A'])->appendTo($root)->save();

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'A'    => '6-9 L1 root',
                'a1'   => '7-8 L2 A',
                'b'    => '2-5 L1 root',
                'b1'   => '3-4 L2 b',
            ],
            $this->shape()
        );
        static::assertSame([6, 9], [$a->leftValue(), $a->rightValue()]);
    }

    /**
     * Nothing has been written, so there is nothing to follow.
     */
    #[Test]
    #[Group('K13')]
    public function aMoveTheModelDidNotWriteIsNotMade(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ]       = $this->tree();
        $before = $this->shape();

        OwnStatementsCategory::$update = static fn() => 0;
        $b->appendTo($a)->save();

        static::assertSame($before, $this->shape());
    }

    /**
     * @return array<string, array{Closure(Builder<OwnStatementsCategory>, OwnStatementsCategory): mixed}>
     */
    public static function deletes(): array
    {
        return [
            'by the qualified key' => [
                static fn(Builder $query, OwnStatementsCategory $node) => $query->whereKey($node->getKey())->delete(),
            ],
            'past the builder'     => [
                static fn(Builder $query, OwnStatementsCategory $node) => $query
                    ->whereKey($node->getKey())
                    ->toBase()
                    ->delete(),
            ],
            'through the table'    => [
                static fn(Builder $query, OwnStatementsCategory $node) => $query->getConnection()
                    ->table('categories')
                    ->delete($node->getKey()),
            ],
        ];
    }

    #[Test]
    #[Group('K13')]
    #[DataProvider('deletes')]
    public function aDeleteMadeByTheModelItselfHandsTheChildrenOver(Closure $delete): void
    {
        ['a' => $a] = $this->tree();

        OwnStatementsCategory::$delete = $delete;
        $a->delete();

        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'a1'   => '2-3 L1 root',
                'b'    => '4-7 L1 root',
                'b1'   => '5-6 L2 b',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * A soft delete of the model's own making: the row is there, and so are its children.
     */
    #[Test]
    #[Group('K13')]
    public function aRowThatIsMarkedInsteadKeepsItsPlace(): void
    {
        ['a' => $a] = $this->tree();
        $before     = $this->shape();

        OwnStatementsCategory::$delete = static fn(Builder $query, OwnStatementsCategory $node) => $query
            ->whereKey($node->getKey())
            ->update(['path' => 'gone']);
        $a->delete();

        static::assertSame($before, $this->shape());
    }

    /**
     * A cast that encrypts gives another value every time it is asked, so what is written is never
     * what the model says is to be written.
     */
    #[Test]
    #[Group('K13')]
    #[TestWith([false])]
    #[TestWith([true])]
    public function aValueThatIsNeverTheSameTwiceDoesNotHoldTheMoveUp(bool $isRedirected): void
    {
        [
            'a'  => $a,
            'a1' => $a1,
            'b'  => $b,
        ] = $this->tree();

        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        Schema::table('categories', static fn(Blueprint $table) => $table->text('path')->nullable()->change());

        if ($isRedirected) {
            OwnStatementsCategory::updating(
                static function (OwnStatementsCategory $node) use ($a1) {
                    $node->parent_id = $a1->getKey();
                }
            );
        }

        $b->mergeCasts(['path' => AsEncryptedArrayObject::class]);
        $b->path           = ['secret' => 1];
        $b->path['secret'] = 2;
        static::assertNotSame($b->getDirty(), $b->getDirty());
        $b->appendTo($a)->save();

        static::assertSame($isRedirected ? '4-7 L3 a1' : '5-8 L2 a', $this->shape()['b']);
        static::assertSame(2, $b->fresh()->mergeCasts(['path' => AsEncryptedArrayObject::class])->path['secret']);
        $this->assertHealthy();
    }

    /**
     * The row and the number of its revision, in one statement.
     */
    #[Test]
    #[Group('K13')]
    #[TestWith([true])]
    #[TestWith([false])]
    public function aRevisionRaisedByTheUpdateItselfGoesAlongWithTheMove(bool $isByColumn): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        Schema::table('categories', static fn(Blueprint $table) => $table->integer('revision')->default(0));

        OwnStatementsCategory::$update = static function (Builder $query, array $dirty) {
            return $query->increment('revision', 1, $dirty);
        };

        if ($isByColumn) {
            $b->parent_id = $a->getKey();
        } else {
            $b->appendTo($a);
        }

        $b->save();

        static::assertSame('5-8 L2 a', $this->shape()['b']);
        static::assertSame(1, $this->fresh($b)->revision);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K13')]
    public function aCounterRaisedByAQueryIsNotTheUpdate(): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        Schema::table('categories', static fn(Blueprint $table) => $table->integer('views')->default(0));

        OwnStatementsCategory::$update = static fn(Builder $query, array $dirty) => $query->toBase()->update($dirty);
        OwnStatementsCategory::updating(
            static function (OwnStatementsCategory $node) {
                $node->newQuery()->whereKey($node->getKey())->increment('views');
            }
        );
        $b->appendTo($a)->save();

        static::assertSame('5-8 L2 a', $this->shape()['b']);
        static::assertSame(1, $this->fresh($b)->views);
        $this->assertHealthy();
    }

    /**
     * The counter is the update itself, or a part of it.
     */
    #[Test]
    #[Group('K13')]
    #[Group('F78')]
    #[Group('fixes')]
    #[TestWith([true])]
    #[TestWith([false])]
    public function aVersionRaisedWithACounterGoesAlongWithTheMove(bool $isAhead): void
    {
        [
            'root' => $root,
            'a'    => $a,
            'b'    => $b,
        ] = $this->tree();
        Schema::table('categories', static fn(Blueprint $table) => $table->integer('version')->default(0));
        VersionedCategory::$isAhead = $isAhead;

        $node = VersionedCategory::query()->findOrFail($b->getKey());

        $node->appendTo($a)->save();
        static::assertSame('5-8 L2 a', $this->shape()['b']);

        $node->prependTo($root)->save();
        static::assertSame('2-5 L1 root', $this->shape()['b']);

        $node->fill(['title' => 'B'])->insertAfter($a)->save();
        static::assertSame('6-9 L1 root', $this->shape()['B']);

        static::assertSame(3, $this->fresh($b)->version);
        $this->assertHealthy();
    }

    /**
     * The counter goes first and is no end to the save: the listeners of the update are still to come.
     */
    #[Test]
    #[Group('K13')]
    #[TestWith([true, true])]
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    #[TestWith([false, false])]
    public function aParentGivenByAListenerIsHeededWithTheVersionRaisedFirst(bool $isMoved, bool $isEarly): void
    {
        [
            'root' => $root,
            'a'    => $a,
            'b'    => $b,
        ] = $this->tree();
        Schema::table('categories', static fn(Blueprint $table) => $table->integer('version')->default(0));
        VersionedCategory::$isAhead = true;

        if (!$isEarly) {
            // The package listens from the moment the model is first used.
            new VersionedCategory();
        }

        VersionedCategory::updating(
            static function (VersionedCategory $node) use ($a) {
                $node->parent_id = $a->getKey();
            }
        );

        $node = VersionedCategory::query()->findOrFail($b->getKey());

        if ($isMoved) {
            $node->prependTo($root);
        }

        $node->fill(['title' => 'B'])->save();

        static::assertSame('5-8 L2 a', $this->shape()['B']);
        $this->assertHealthy();
    }

    /**
     * A single tree has its root.
     */
    #[Test]
    #[Group('K13')]
    public function aSecondRootWrittenByTheModelItselfIsReported(): void
    {
        ['b' => $b] = $this->tree();
        OwnStatementsCategory::$update = static fn(Builder $query, array $dirty) => $query->toBase()->update($dirty);
        OwnStatementsCategory::updating(
            static function (OwnStatementsCategory $node) {
                $node->parent_id = null;
            }
        );

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Can not move a node as the root when Model is not set to "MultiTree"');

        $b->fill(['title' => 'B'])->save();
    }

    /**
     * The statement of the model finds nothing to write to, and there is no row to follow.
     */
    #[Test]
    #[Group('K13')]
    public function aRowThatIsGoneByNowIsNotFollowed(): void
    {
        $b = $this->tree()['b'];
        OwnStatementsCategory::$update = static fn(Builder $query, array $dirty) => $query->toBase()->update($dirty);

        $this->fresh($b)->delete();
        $before = $this->shape();

        $b->fill(['title' => 'B'])->save();

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }
}
