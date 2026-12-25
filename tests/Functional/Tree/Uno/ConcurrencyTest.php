<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\Category;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

/**
 * Inserting a node is several statements — read the target, shift the bounds to make room,
 * write the row — and the tree is not valid between them. `Readme.md` puts the responsibility
 * for that on the application: "It is highly recommended to use a database that supports
 * transactions (like PostgreSQL) to protect tree structures from corruption."
 *
 * PHPUnit runs on one thread, so the race is staged rather than raced: a second connection
 * writes as soon as the first one has shifted the bounds, which puts it exactly in the window
 * between the shift and the insert. Deterministic, and the same failure a real second process
 * would cause.
 */
class ConcurrencyTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    public function setUp(): void
    {
        parent::setUp();

        config(['database.connections.rival' => config('database.connections.pgsql')]);
    }

    protected function tearDown(): void
    {
        DB::purge('rival');

        parent::tearDown();
    }

    private function createRootNode(): Category
    {
        /** @var Category $root */
        $root = static::model(['title' => 'root']);
        $root->makeRoot()->save();

        return $root->refresh();
    }

    /**
     * Inserts a competing node on a second connection, either right after the first shift of the
     * bounds or from inside a `creating` listener, then returns what that attempt threw, if
     * anything.
     */
    private function raceOn(Category $root, ?string $lockTimeout = null, bool $isEarly = false): callable
    {
        $outcome = new class {
            public ?Throwable $error = null;
            public bool $ran         = false;
        };

        $attempt = static function () use ($root, $lockTimeout, $outcome) {
            if ($outcome->ran) {
                return;
            }
            $outcome->ran = true;

            try {
                if ($lockTimeout !== null) {
                    DB::connection('rival')->statement("SET lock_timeout = '$lockTimeout'");
                }

                /** @var Category $rivalRoot */
                $rivalRoot = Category::on('rival')->whereKey($root->getKey())->first();

                $rival = new Category(['title' => 'rival']);
                $rival->setConnection('rival');
                $rival->prependTo($rivalRoot)->save();
            } catch (Throwable $e) {
                $outcome->error = $e;
            }
        };

        if ($isEarly) {
            Category::creating($attempt);
        } else {
            DB::listen(
                static fn(QueryExecuted $query) => str_starts_with($query->sql, 'update') ? $attempt() : null
            );
        }

        return static fn(): ?Throwable => $outcome->error;
    }

    /**
     * The hazard itself. Both writers read the same bounds, both make room at the same place,
     * and both land on it.
     */
    #[Test]
    #[Group('K11')]
    public function twoWritersWithoutATransactionCorruptTheTree(): void
    {
        $root  = $this->createRootNode();
        $error = $this->raceOn($root);

        /** @var Category $mine */
        $mine = static::model(['title' => 'mine']);
        $mine->prependTo($root)->save();

        static::assertNull($error(), 'the rival was expected to get through');

        $bounds = Category::query()
            ->whereIn('title', ['rival', 'mine'])
            ->get()
            ->map(static fn(Category $n) => [$n->leftValue(), $n->rightValue()])
            ->all();

        static::assertSame($bounds[0], $bounds[1], 'both nodes should have landed on the same bounds');
        static::assertTrue((new HealthyChecker(Category::class))->isBroken());
    }

    /**
     * And the remedy the readme names. The rival's own shift has to touch a row this
     * transaction already holds, so it waits — here only briefly, because the connection is
     * told to give up rather than hang the test.
     */
    #[Test]
    #[Group('K11')]
    public function aTransactionKeepsTheSecondWriterOut(): void
    {
        $root  = $this->createRootNode();
        $error = $this->raceOn($root, '300ms');

        DB::connection()->transaction(
            static function () use ($root) {
                /** @var Category $mine */
                $mine = static::model(['title' => 'mine']);
                $mine->prependTo($root)->save();
            }
        );

        static::assertInstanceOf(QueryException::class, $error());
        static::assertStringContainsString('lock timeout', $error()->getMessage());

        static::assertSame(
            [
                'root',
                'mine',
            ],
            Category::query()->defaultOrder()->get()->pluck('title')->all()
        );
        static::assertFalse((new HealthyChecker(Category::class))->isBroken());
    }

    /**
     * The second writer has read where to go, the first one commits, and the second one goes on by the
     * numbers it has. Both did everything in a transaction.
     */
    #[Test]
    #[Group('K11')]
    public function aTransactionAloneDoesNotKeepThemApart(): void
    {
        static::assertNull($this->raceInTransactions(isLocked: false));
        static::assertTrue((new HealthyChecker(Category::class))->isBroken());
    }

    /**
     * What the documentation tells to do about it. Whoever comes second does not get to read the bounds
     * before the first one is done.
     */
    #[Test]
    #[Group('K11')]
    public function aLockOnTheRootDoes(): void
    {
        $error = $this->raceInTransactions(isLocked: true);

        static::assertInstanceOf(QueryException::class, $error);
        static::assertStringContainsString('lock timeout', $error->getMessage());
        static::assertFalse((new HealthyChecker(Category::class))->isBroken());
    }

    /**
     * Puts a node into a branch, and another one ahead of that branch from a second connection as soon
     * as the bounds have been read.
     *
     * @return Throwable|null What the second connection was told
     */
    private function raceInTransactions(bool $isLocked): ?Throwable
    {
        $root   = $this->createRootNode();
        $branch = static::model(['title' => 'branch']);
        $branch->appendTo($root)->save();

        $write = static function (string $connection, string $title, Category $parent) use ($isLocked): void {
            DB::connection($connection)->transaction(
                static function () use ($connection, $title, $parent, $isLocked) {
                    if ($isLocked) {
                        Category::on($connection)->root()->lockForUpdate()->first();
                    }

                    $node = new Category(['title' => $title]);
                    $node->setConnection($connection);
                    $node->prependTo($parent)->save();
                }
            );
        };

        $rivalRoot = Category::on('rival')->whereKey($root->getKey())->sole();
        $hasRun    = false;
        $error     = null;

        DB::connection('rival')->statement("SET lock_timeout = '300ms'");
        DB::listen(
            static function (QueryExecuted $query) use ($write, $rivalRoot, &$hasRun, &$error) {
                $isRead = str_starts_with($query->sql, 'select') && !str_contains($query->sql, 'for update');

                if ($hasRun || !$isRead) {
                    return;
                }

                $hasRun = true;

                try {
                    $write('rival', 'rival', $rivalRoot);
                } catch (Throwable $e) {
                    $error = $e;
                }
            }
        );

        $write((string)config('database.default'), 'mine', $branch);

        static::assertTrue($hasRun);

        return $error;
    }

    /**
     * A listener of the application takes its time. Whoever gets in meanwhile is done before the
     * room is made, so the place is worked out from what they left.
     */
    #[Test]
    #[Group('K11')]
    public function aWriterWhoCameWhileAListenerRanIsReckonedWith(): void
    {
        $root  = $this->createRootNode();
        $error = $this->raceOn($root, isEarly: true);

        /** @var Category $mine */
        $mine = static::model(['title' => 'mine']);
        $mine->appendTo($root)->save();

        static::assertNull($error());
        static::assertSame(
            [
                'root',
                'rival',
                'mine',
            ],
            Category::query()->defaultOrder()->get()->pluck('title')->all()
        );
        static::assertFalse((new HealthyChecker(Category::class))->isBroken());
    }

    /**
     * The in-process half of the same problem, which the package does defend against: a target
     * loaded before someone else moved it is re-read before the bounds are used.
     */
    #[Test]
    public function aStaleTargetIsRefreshedBeforeInserting(): void
    {
        $root = $this->createRootNode();

        /** @var Category $stale */
        $stale = Category::query()->whereKey($root->getKey())->first();

        /** @var Category $first */
        $first = static::model(['title' => 'first']);
        $first->appendTo($root->refresh())->save();

        // $stale still holds 1..2 in memory while the row is now 1..4.
        static::assertSame([1, 2], [$stale->leftValue(), $stale->rightValue()]);

        /** @var Category $second */
        $second = static::model(['title' => 'second']);
        $second->appendTo($stale)->save();

        static::assertSame(
            [
                'root',
                'first',
                'second',
            ],
            Category::query()->defaultOrder()->get()->pluck('title')->all()
        );
        static::assertFalse((new HealthyChecker(Category::class))->isBroken());
    }
}
