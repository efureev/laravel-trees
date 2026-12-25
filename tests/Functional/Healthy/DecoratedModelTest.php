<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Healthy;

use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\DecoratedCategory;
use Fureev\Trees\Tests\models\v5\NonTreeModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The checks and the repair count and compare rows by the queries of the model. Whatever else a
 * model adds to those, an order or a column that counts, has no say in it, and neither has the
 * prefix of the tables on its connection.
 */
class DecoratedModelTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<DecoratedCategory>
     */
    protected static function modelClass(): string
    {
        return DecoratedCategory::class;
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        // The data sets differ in the prefix, and it has to be there before the table is.
        $app['config']->set('database.connections.pgsql.prefix', ($this->providedData()[0] ?? ''));
        $app['config']->set('database.connections.pgsql.prefix_indexes', false);
    }

    public function setUp(): void
    {
        parent::setUp();

        Schema::create(
            (new NonTreeModel())->getTable(),
            static function (Blueprint $table) {
                $table->id();
                $table->integer('category_id');
            }
        );
    }

    #[Test]
    #[Group('K22')]
    #[Group('F65')]
    #[Group('fixes')]
    #[TestWith([''])]
    #[TestWith(['app_'])]
    public function aHealthyTreeIsToldFromABrokenOne(string $prefix): void
    {
        $this->node('d');
        $root = $this->node('c');
        $b    = $this->node('b', $root);
        $this->node('a', $b);

        $checks = static fn() => array_filter((new HealthyChecker(DecoratedCategory::class))->check());
        $rows   = DB::table('decorated_categories');

        static::assertSame([], $checks());
        static::assertSame(0, DecoratedCategory::fixTree());
        static::assertSame([1 => 0, 2 => 0], DecoratedCategory::query()->fixMultiTree());

        (clone $rows)->where('title', 'c')->update(['rgt' => 60]);
        static::assertSame(['RangeCheck' => 1], array_diff_key($checks(), ['OddnessCheck' => 1]));

        (clone $rows)->where('title', 'c')->update(['rgt' => 6]);
        (clone $rows)->where('title', 'a')->update(['lvl' => 7]);
        static::assertSame(['WrongParentCheck' => 1], $checks());

        (clone $rows)->where('title', 'a')->update(['parent_id' => null]);
        static::assertSame(['WrongParentCheck' => 1, 'RootCheck' => 1], $checks());

        (clone $rows)->where('title', 'a')->update(['parent_id' => $b->getKey(), 'tree_id' => 1]);
        static::assertSame(2, DecoratedCategory::fixTree());
        static::assertSame([], $checks());
    }
}
