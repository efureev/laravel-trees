<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTestCase;
use Fureev\Trees\Tests\models\v5\ArchivedMultiCategory;
use Fureev\Trees\Database\Migrate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Reads go to a replica that has not caught up. What a write rests on is asked of the server that
 * is written to. The replica here is a schema with the same table in it, and nothing ever gets there.
 */
class ReadReplicaTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $table = (new ArchivedMultiCategory())->getTable();

        DB::statement('drop schema if exists replica cascade');
        DB::statement('create schema replica');

        foreach (['replica', 'public'] as $schema) {
            DB::statement("set search_path to $schema");
            Schema::create(
                $table,
                static function (Blueprint $table) {
                    $table->integerIncrements('id');
                    $table->string('title');
                    Migrate::columnsFromModel($table, ArchivedMultiCategory::class);
                    $table->softDeletes();
                }
            );
        }

        $config = config('database.connections.pgsql');
        unset($config['url']);
        config(
            [
                'database.connections.split' => [
                    ...$config,
                    'read'  => ['search_path' => 'replica'],
                    'write' => ['search_path' => 'public'],
                ],
                'database.default'           => 'split',
            ]
        );
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql')->statement('drop schema if exists replica cascade');

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function rows(): array
    {
        return DB::connection('pgsql')
            ->table((new ArchivedMultiCategory())->getTable())
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn($row) => [$row->title => "t$row->tree_id $row->lft-$row->rgt L$row->lvl"])
            ->all();
    }

    #[Test]
    #[Group('K17')]
    #[Group('F71')]
    #[Group('fixes')]
    public function aWriteDoesNotRestOnTheReplica(): void
    {
        ArchivedMultiCategory::create(['title' => 'one']);
        $two = ArchivedMultiCategory::create(['title' => 'two']);

        $a = $two->children()->create(['title' => 'a']);
        $b = $two->children()->create(['title' => 'b']);
        $c = $two->children()->create(['title' => 'c']);

        $b->parent_id = $a->getKey();
        $b->save();

        static::assertTrue($c->up());
        static::assertSame(
            [
                'one' => 't1 1-2 L0',
                'two' => 't2 1-8 L0',
                'a'   => 't2 4-7 L1',
                'b'   => 't2 5-6 L2',
                'c'   => 't2 2-3 L1',
            ],
            $this->rows()
        );
        static::assertSame(0, ArchivedMultiCategory::query()->count(), 'The replica has seen none of it.');
    }

    #[Test]
    #[Group('K17')]
    #[Group('F71')]
    #[Group('fixes')]
    public function aTakenTreeIsTakenWhateverTheReplicaSays(): void
    {
        (new ArchivedMultiCategory(['title' => 'one']))->setTree(5)->makeRoot()->save();
        $two = ArchivedMultiCategory::create(['title' => 'two']);

        foreach ([new ArchivedMultiCategory(['title' => 'three']), $two] as $node) {
            try {
                $node->setTree(5)->makeRoot()->save();
                static::fail('The tree has a root.');
            } catch (UniqueRootException) {
                static::assertSame(['one' => 't5 1-2 L0', 'two' => 't6 1-2 L0'], $this->rows());
            }
        }
    }

    /**
     * A node that is handed over for its tree to be repaired is looked up where it was written.
     */
    #[Test]
    #[Group('K17')]
    public function aRepairLooksTheNodeUpWhereItWasWritten(): void
    {
        $root = ArchivedMultiCategory::create(['title' => 'root']);
        $root->children()->create(['title' => 'node']);

        ArchivedMultiCategory::fixTree($root);

        static::assertSame([1, 4], [$root->leftValue(), $root->rightValue()]);
        static::assertSame(['root' => 't1 1-4 L0', 'node' => 't1 2-3 L1'], $this->rows());
    }
}
