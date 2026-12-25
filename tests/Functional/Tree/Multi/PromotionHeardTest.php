<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Closure;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\OwnStatementsMultiCategory;
use Fureev\Trees\Tests\models\v5\VersionedMultiCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A new tree gets the next free id. Between the time it is picked and the time it is written the
 * listeners of the application have their turn, and may start a tree of their own.
 */
class PromotionHeardTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<OwnStatementsMultiCategory>
     */
    protected static function modelClass(): string
    {
        return OwnStatementsMultiCategory::class;
    }

    protected function tearDown(): void
    {
        OwnStatementsMultiCategory::$update = null;

        parent::tearDown();
    }

    /**
     * root(node(leaf))
     */
    private function branch(): OwnStatementsMultiCategory
    {
        $node = $this->node('node', $this->node('root'));
        $this->node('leaf', $node);

        return $this->fresh($node);
    }

    /**
     * @param Closure(OwnStatementsMultiCategory): mixed $do
     */
    private function hear(string $event, string $title, Closure $do): void
    {
        $isDone = false;

        OwnStatementsMultiCategory::$event(
            static function (OwnStatementsMultiCategory $node) use ($title, $do, &$isDone) {
                if (!$isDone && $node->title === $title) {
                    $isDone = true;
                    $do($node);
                }
            }
        );
    }

    private function writePastTheBuilder(): void
    {
        OwnStatementsMultiCategory::$update = static fn(Builder $query, array $dirty) => $query
            ->toBase()
            ->update($dirty);
    }

    #[Test]
    #[Group('K29')]
    #[Group('F77')]
    #[Group('fixes')]
    #[TestWith([false, false])]
    #[TestWith([false, true])]
    #[TestWith([true, false])]
    #[TestWith([true, true])]
    public function aTreeStartedMeanwhileKeepsItsId(bool $isOwnStatement, bool $isTrashed): void
    {
        $node = $this->branch();
        $this->hear('updating', 'node', fn() => $isTrashed ? $this->node('new')->delete() : $this->node('new'));

        if ($isOwnStatement) {
            $this->writePastTheBuilder();
        }

        $node->makeRoot()->save();

        static::assertSame(
            [
                'root' => 't1 1-2 L0 -',
                'node' => 't3 1-4 L0 -',
                'leaf' => 't3 2-3 L1 node',
                'new'  => 't2 1-2 L0 -' . ($isTrashed ? ' trashed' : ''),
            ],
            $this->shape()
        );
        static::assertSame(3, $node->treeValue());
    }

    #[Test]
    #[Group('K29')]
    #[Group('F77')]
    #[Group('fixes')]
    #[TestWith(['save'])]
    #[TestWith(['saveOrIgnore'])]
    public function soDoesOneStartedWhileARootIsInserted(string $save): void
    {
        $this->hear('creating', 'node', fn() => $this->node('new')->delete());

        $node = static::model(['title' => 'node']);
        $node->$save();

        static::assertSame(['new' => 't1 1-2 L0 - trashed', 'node' => 't2 1-2 L0 -'], $this->shape());
        static::assertSame(2, $node->treeValue());
    }

    /**
     * The one that was asked for by its id is another matter: there is no next best.
     */
    #[Test]
    #[Group('K29')]
    #[Group('F77')]
    #[Group('fixes')]
    public function aTreeAskedForByItsIdIsRefusedOnceItIsTaken(): void
    {
        $node   = $this->branch();
        $before = $this->shape();
        $this->hear(
            'updating',
            'node',
            static fn() => static::model(['title' => 'new'])->setTree(7)->makeRoot()->save()
        );

        try {
            $node->setTree(7)->makeRoot()->save();
            static::fail('The listener was there first.');
        } catch (UniqueRootException) {
        }

        static::assertSame([...$before, 'new' => 't7 1-2 L0 -'], $this->shape());

        $node->setTree(8)->makeRoot()->save();
        static::assertSame('t8 1-4 L0 -', $this->shape()['node']);
        static::assertSame('t8 2-3 L1 node', $this->shape()['leaf']);
    }

    /**
     * The node leaves the tree its row names, and not the one the object has in mind.
     */
    #[Test]
    #[Group('K29')]
    #[Group('F45')]
    #[Group('fixes')]
    #[TestWith([false, null])]
    #[TestWith([true, null])]
    #[TestWith([false, 7])]
    public function aNodeTheListenerHasMovedLeavesTheTreeItIsIn(bool $isOwnStatement, ?int $tree): void
    {
        $node  = $this->branch();
        $other = $this->node('other');
        $this->node('last', $other);
        $this->hear(
            'updating',
            'node',
            fn(OwnStatementsMultiCategory $node) => $this->fresh($node)->prependTo($this->fresh($other))->save()
        );

        if ($isOwnStatement) {
            $this->writePastTheBuilder();
        }

        if ($tree !== null) {
            $node->setTree($tree);
        }

        $node->makeRoot()->save();
        $tree ??= 3;

        static::assertSame(
            [
                'root'  => 't1 1-2 L0 -',
                'node'  => "t$tree 1-4 L0 -",
                'leaf'  => "t$tree 2-3 L1 node",
                'other' => 't2 1-4 L0 -',
                'last'  => 't2 2-3 L1 other',
            ],
            $this->shape()
        );
    }

    /**
     * A listener ahead of the package's that answers keeps it from hearing of the update at all.
     */
    #[Test]
    #[Group('K14')]
    public function anAnswerAheadOfThePackageDoesNotKeepANodeFromBecomingARoot(): void
    {
        $node = $this->branch();

        OwnStatementsMultiCategory::flushEventListeners();
        OwnStatementsMultiCategory::updating(static fn() => true);
        OwnStatementsMultiCategory::bootUseNestedSet();

        $node->makeRoot()->save();

        static::assertSame('t2 1-4 L0 -', $this->shape()['node']);
        static::assertSame('t2 2-3 L1 node', $this->shape()['leaf']);
    }

    /**
     * With the version raised first the listeners are called twice, and the place is worked out twice.
     */
    #[Test]
    #[Group('K29')]
    #[TestWith([false])]
    #[TestWith([true])]
    public function anIdPickedTwiceIsNotOneThatWasAskedFor(bool $isByColumn): void
    {
        $id = $this->branch()->getKey();
        Schema::table(
            'archived_categories_multi',
            static fn(Blueprint $table) => $table->integer('version')->default(0)
        );

        VersionedMultiCategory::$isAhead = true;
        $isDone = false;
        VersionedMultiCategory::updating(
            function () use (&$isDone) {
                if (!$isDone) {
                    $isDone = true;
                    $this->node('new');
                }
            }
        );

        $node = VersionedMultiCategory::query()->findOrFail($id);
        $isByColumn ? $node->parent_id = null : $node->makeRoot();
        $node->save();

        static::assertSame(
            [
                'root' => 't1 1-2 L0 -',
                'node' => 't3 1-4 L0 -',
                'leaf' => 't3 2-3 L1 node',
                'new'  => 't2 1-2 L0 -',
            ],
            $this->shape()
        );
    }
}
