<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Database\Migrate;
use Fureev\Trees\Healthy\HealthyChecker;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

trait Repairing
{
    /**
     * Writes past the model, as a careless import does.
     *
     * @param array<string, mixed> $values column names or the names of the accessors: left, right, level, parent, tree
     */
    private function damage(array $values, string ...$titles): void
    {
        $model = static::model();
        $row   = [];

        foreach ($values as $name => $value) {
            $row[(string)$model->{"{$name}Attribute"}()] = $value;
        }

        $model->newQueryWithoutScopes()->toBase()->whereIn('title', $titles)->update($row);
    }

    private function assertBroken(): void
    {
        $checker = new HealthyChecker(static::modelClass());

        static::assertTrue($checker->isBroken());
        static::assertGreaterThan(0, $checker->getTotalErrors());
    }

    #[Test]
    #[Group('H01')]
    public function aSoundTreeIsReportedSoundAndLeftAlone(): void
    {
        $this->plant('root(a(a1 a2) b)');
        $rows = $this->rows();

        $this->assertHealthy();
        static::assertSame(0, static::modelClass()::fixTree());
        static::assertSame(0, array_sum(static::modelClass()::fixMultiTree()));
        static::assertSame($rows, $this->rows());
    }

    #[Test]
    #[Group('H02')]
    #[Group('F27')]
    #[Group('fixes')]
    public function boundsWrittenPastTheModelAreFoundAndRepaired(): void
    {
        $this->plant('root(a(a1 a2) b(b1) c)');
        $this->damage(['left' => 40, 'right' => 41, 'level' => 7], 'b1');
        $this->damage(['right' => 3], 'root');
        $this->assertBroken();

        static::assertSame(2, static::modelClass()::fixTree());

        $this->assertForest('root(a(a1 a2) b(b1) c)');
        $this->assertHealthy();
    }

    #[Test]
    #[Group('H03')]
    public function anImportOfParentLinksAloneBecomesATree(): void
    {
        $this->plant('root(a(a1 a2) b(b1))');
        $this->damage(['left' => 0, 'right' => 0, 'level' => 0], 'root', 'a', 'a1', 'a2', 'b', 'b1');
        $this->assertBroken();

        static::modelClass()::fixTree();

        $this->assertHealthy();
        static::assertSame('a', $this->node('a1')->parent?->title);
        static::assertSame('a', $this->node('a2')->parent?->title);
        static::assertSame('b', $this->node('b1')->parent?->title);
        static::assertSame(5, $this->node('root')->descendants()->count());
    }

    #[Test]
    #[Group('H04')]
    public function aBranchWhoseParentIsGoneHangsFromTheRoot(): void
    {
        $this->plant('root(a(a1(a11 a12)) b)');
        $this->damage(['parent' => $this->absentKey()], 'a1');
        $this->assertBroken();

        static::modelClass()::fixTree();

        $this->assertForest('root(a b a1(a11 a12))');
        $this->assertHealthy();
    }

    #[Test]
    #[Group('H05')]
    public function aCycleOfParentsIsOpened(): void
    {
        $this->plant('root(a(a1) b)');
        $this->damage(['parent' => $this->node('b')->getKey()], 'a');
        $this->damage(['parent' => $this->node('a')->getKey()], 'b');
        $this->assertBroken();

        static::modelClass()::fixTree();

        $this->assertHealthy();
        static::assertSame('a', $this->node('a1')->parent?->title, 'The leaf is below the cycle, not on it.');
        static::assertSame(3, $this->node('root')->descendants()->count());
    }

    #[Test]
    #[Group('H06')]
    public function oneBranchIsRepaired(): void
    {
        $this->plant('root(a(a1 a2) b(b1))');
        $this->damage(['level' => 9], 'a1');
        $this->damage(['level' => 9], 'b1');

        static::assertSame(1, static::model()->newQuery()->fixSubTree($this->node('a')));

        static::assertSame([2, 9], [$this->node('a1')->levelValue(), $this->node('b1')->levelValue()]);
        static::modelClass()::fixTree();
        $this->assertForest('root(a(a1 a2) b(b1))');
    }

    #[Test]
    #[Group('H07')]
    public function whatADeleteThroughAQueryLeftBehindIsRepaired(): void
    {
        $this->plant('root(a(a1 a2) b)');
        static::model()->newQueryWithoutScopes()->toBase()->where('title', 'a')->delete();
        $this->assertBroken();

        static::modelClass()::fixTree();

        $this->assertForest('root(b a1 a2)');
        $this->assertHealthy();

        // One branch closes up, and what follows it moves along.
        $this->make('b1')->appendTo($this->node('b'))->save();
        $this->make('b2')->appendTo($this->node('b'))->save();
        static::model()->newQueryWithoutScopes()->toBase()->where('title', 'b1')->delete();
        static::assertSame(5, static::model()->newQuery()->fixSubTree($this->node('b')));
        $this->assertForest('root(b(b2) a1 a2)');
    }

    /**
     * The bounds of the branch are read from its row. A sound tree used to be broken by an object
     * that did not know of the last write.
     */
    #[Test]
    #[Group('H12')]
    public function aBranchIsRepairedThroughAnObjectOutOfDate(): void
    {
        $this->plant('root(c a(a1) b)');
        $node        = $this->node('a');
        $node->title = 'not saved yet';

        foreach (['a2', 'a3'] as $title) {
            $this->make($title)->appendTo($this->node('a'))->save();
        }
        $this->node('c')->appendTo($this->node('b'))->save();

        static::assertSame(0, static::model()->newQuery()->fixSubTree($node));
        $this->assertForest('root(a(a1 a2 a3) b(c))');
        static::assertSame($this->node('a')->getBounds(), $node->getBounds());

        // What is not the business of a repair is left for the caller to save.
        static::assertSame(['title' => 'not saved yet'], $node->getDirty());
    }

    /**
     * Every number is used once, every parent is one level up and around its child, and the tree is
     * broken all the same.
     */
    #[Test]
    #[Group('H13')]
    #[Group('F52')]
    #[Group('fixes')]
    public function damageThatAddsUpIsFoundAndRepaired(): void
    {
        $damages = [
            // Astride one another.
            function () {
                $this->damage(['left' => 2, 'right' => 5], 'a');
                $this->damage(['left' => 4, 'right' => 7], 'b');
                $this->damage(['left' => 3, 'right' => 6], 'c');
            },
            // Inside a node that is not the parent.
            function () {
                $this->damage(['left' => 2, 'right' => 5], 'a');
                $this->damage(['left' => 3, 'right' => 4], 'b');
            },
            // A child that sticks out of its parent.
            function () {
                $this->damage(['left' => 2, 'right' => 4], 'a');
                $this->damage(
                    [
                        'left'   => 3,
                        'right'  => 5,
                        'level'  => 2,
                        'parent' => $this->node('a')->getKey(),
                    ],
                    'b'
                );
            },
            // A root that is not at the top.
            function () {
                $this->damage(['level' => 1], 'root');
                $this->damage(['level' => 2], 'a', 'b', 'c');
            },
        ];

        foreach ($damages as $damage) {
            $this->onceOnly(
                function () use ($damage) {
                    $this->plant('root(a b c)');
                    $damage();
                    $this->assertBroken();

                    $model = static::modelClass();
                    $model::fixTree($this->node('root'));
                    $this->assertHealthy();
                }
            );
        }
    }

    #[Test]
    #[Group('H08')]
    public function anEmptyTableIsSound(): void
    {
        static::assertFalse((new HealthyChecker(static::modelClass()))->isBroken());
        static::assertSame(0, static::modelClass()::fixTree());
    }

    #[Test]
    #[Group('H09')]
    public function roomIsMadeByHand(): void
    {
        $this->plant('root(a b)');
        $b = $this->node('b');

        $b->newNestedSetQuery()->treeCondition()->makeGap($b->leftValue(), 2);

        static::assertSame([6, 7], [$this->node('b')->leftValue(), $this->node('b')->rightValue()]);
        static::assertSame([1, 8], [$this->node('root')->leftValue(), $this->node('root')->rightValue()]);
        static::assertSame([2, 3], [$this->node('a')->leftValue(), $this->node('a')->rightValue()]);
        $this->assertBroken();
    }

    /**
     * Nothing of the package runs without the events of the model, so this is a write past it.
     */
    #[Test]
    #[Group('L01')]
    public function aQuietDeleteLeavesAHoleForTheRepairToClose(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a1');

        method_exists($node, 'forceDeleteQuietly') ? $node->forceDeleteQuietly() : $node->deleteQuietly();
        $this->assertBroken();

        static::modelClass()::fixTree();
        $this->assertForest('root(a b)');
    }

    #[Test]
    #[Group('L02')]
    public function aQuietChangeOfTheParentColumnWaitsForTheRepair(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a1');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('b')->getKey());

        $node->saveQuietly();
        $this->assertBroken();

        static::modelClass()::fixTree();
        $this->assertForest('root(a b(a1))');
    }

    #[Test]
    #[Group('L03')]
    public function aNodeCanNotBeCreatedQuietly(): void
    {
        $this->plant('root(a)');

        $this->onceOnly(
            function () {
                $this->expectException(QueryException::class);
                $this->make('new')->appendTo($this->node('a'))->saveQuietly();
            }
        );
    }

    #[Test]
    #[Group('S01')]
    public function theColumnsAreAddedToATableAndTakenAway(): void
    {
        $model   = static::model();
        $schema  = $model->getConnection()->getSchemaBuilder();
        $columns = $model->getTreeConfig()->columnsNames();
        $names   = static fn() => array_values(array_intersect($columns, $schema->getColumnListing('shelves')));

        $schema->create(
            'shelves',
            static function (Blueprint $table) {
                $table->id();
                Migrate::columnsFromModel($table, static::modelClass());
            }
        );
        static::assertSame($columns, $names());

        $schema->table(
            'shelves',
            static fn(Blueprint $table) => (new Migrate($model->getTreeBuilder(), $table))->dropColumns()
        );
        static::assertSame([], $names());
    }
}
