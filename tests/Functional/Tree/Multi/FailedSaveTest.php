<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\MultiCategory;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A save that did not go through must not leave anything that a later one acts on: neither a
 * promotion read off `parent_id`, nor a tree id picked for a root that never came to be.
 */
class FailedSaveTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<MultiCategory>
     */
    protected static function modelClass(): string
    {
        return MultiCategory::class;
    }

    private function uniqueTitles(): void
    {
        Schema::table('categories_multi', static fn(Blueprint $table) => $table->unique('title'));
    }

    /**
     * PostgreSQL gives up on a transaction after the first error; a savepoint keeps it going, as
     * it would in an application that catches the exception.
     */
    private function violate(MultiCategory $node): void
    {
        try {
            DB::transaction(static fn() => $node->save());
        } catch (QueryException) {
            return;
        }

        static::fail('The title should have been taken.');
    }

    #[Test]
    public function aPromotionTheDatabaseRefusedIsNotCarriedOutLater(): void
    {
        $this->uniqueTitles();
        $root = $this->node('root');
        $this->node('a', $root);
        $b = $this->node('b', $root);

        $b->title     = 'a';
        $b->parent_id = null;
        $this->violate($b);

        $b->refresh();
        $b->title = 'fine';
        $b->save();

        static::assertSame('t1 4-5 L1 root', $this->shape()['fine']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F18')]
    #[Group('fixes')]
    public function aRefusedTreeIdIsForgottenByRefresh(): void
    {
        $this->node('one');
        $two    = $this->node('two');
        $before = $this->shape();

        try {
            $two->setTree(1)->save();
            static::fail('The tree is taken.');
        } catch (UniqueRootException) {
            static::assertSame(1, $two->treeValue());
        }

        $two->refresh();
        static::assertFalse($two->isDirty());

        $two->path = [1];
        static::assertTrue($two->save());

        static::assertSame($before, $this->shape());
    }

    #[Test]
    public function aVetoedPromotionPicksItsTreeAnew(): void
    {
        $child = $this->node('child', $this->node('root'));
        $veto  = true;

        MultiCategory::updating(
            static function () use (&$veto) {
                return $veto ? false : null;
            }
        );

        static::assertFalse($child->makeRoot()->save());

        $this->node('other');
        $veto = false;

        static::assertTrue($child->makeRoot()->save());
        static::assertSame('t3 1-2 L0 -', $this->shape()['child']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F18')]
    #[Group('fixes')]
    public function aNewRootTheDatabaseRefusedPicksItsTreeAnew(): void
    {
        $this->uniqueTitles();
        $this->node('taken');

        $node = static::model(['title' => 'taken']);
        $this->violate($node);

        $this->node('other');

        $node->title = 'free';
        $node->save();

        static::assertSame('t3 1-2 L0 -', $this->shape()['free']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F18')]
    #[Group('fixes')]
    public function aNewNodeTheDatabaseRefusedGoesWhereItsParentColumnSays(): void
    {
        $this->uniqueTitles();
        $one = $this->node('one');
        $two = $this->node('two');

        $node            = static::model(['title' => 'one']);
        $node->parent_id = $one->getKey();
        $this->violate($node);

        $node->title     = 'free';
        $node->parent_id = $two->getKey();
        $node->save();
        static::assertSame('t2 2-3 L1 two', $this->shape()['free']);

        $node            = static::model(['title' => 'one']);
        $node->parent_id = $one->getKey();
        $this->violate($node);

        $node->title     = 'root';
        $node->parent_id = null;
        $node->save();
        static::assertSame('t3 1-2 L0 -', $this->shape()['root']);
        $this->assertHealthy();
    }

    /**
     * The place an insert was promised goes with the insert.
     */
    #[Test]
    public function anInsertCalledOffCanBecomeARoot(): void
    {
        $root      = $this->node('one');
        $isRefused = true;
        static::modelClass()::creating(
            static function () use (&$isRefused) {
                return $isRefused ? false : null;
            }
        );

        $node = static::model(['title' => 'two'])->appendTo($root);
        static::assertFalse($node->save());

        $isRefused = false;
        static::assertTrue($node->makeRoot()->save());

        static::assertSame(['one' => 't1 1-2 L0 -', 'two' => 't2 1-2 L0 -'], $this->shape());
    }
}
