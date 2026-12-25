<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\OverridingCategory;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A model may override whatever Eloquent lets it, in the class that uses the tree or in a trait next
 * to it. The package must not depend on a method of Eloquent's that it is not known to take.
 */
class ModelOverridesTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<OverridingCategory>
     */
    protected static function modelClass(): string
    {
        return OverridingCategory::class;
    }

    #[Test]
    #[Group('K13')]
    public function aModelThatOverridesEloquentKeepsItsTree(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $this->node('b', $root);
        $c = static::model(['title' => 'c'])->prependTo($root);
        $c->saveOrIgnore();

        // The overrides are still the model's, whatever else Eloquent calls them for.
        static::assertContains('getAttributesForInsert', $a->calls);
        static::assertContains('performInsertOrIgnore', $c->calls);
        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'a'    => '4-7 L1 root',
                'a1'   => '5-6 L2 a',
                'b'    => '8-9 L1 root',
                'c'    => '2-3 L1 root',
            ],
            $this->shape()
        );

        $a = $this->fresh($a);
        $a->delete();

        static::assertContains('touchOwners', $a->calls);
        static::assertContains('performDeleteOnModel', $a->calls);
        static::assertSame(
            [
                'root' => '1-8 L0 -',
                'a1'   => '4-5 L1 root',
                'b'    => '6-7 L1 root',
                'c'    => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * The subtree follows the row, so it stays when the update has found no row to write to.
     */
    #[Test]
    #[Group('K13')]
    #[Group('F59')]
    #[Group('fixes')]
    public function aConditionOnTheUpdateDecidesOnTheMoveAsWell(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $free = $this->node('free', $root);
        $lock = $this->node('locked', $root);

        $free->appendTo($a)->save();
        $lock->appendTo($a)->save();

        static::assertContains('performUpdate', $free->calls);
        static::assertSame(
            [
                'root'   => '1-8 L0 -',
                'a'      => '2-5 L1 root',
                'free'   => '3-4 L2 a',
                'locked' => '6-7 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * The children are with their grandparent by then, and the row that stayed keeps its room.
     */
    #[Test]
    #[Group('K13')]
    #[Group('F59')]
    #[Group('fixes')]
    public function aConditionOnTheDeleteLeavesTheRowItsRoom(): void
    {
        $root = $this->node('root');
        $lock = $this->node('locked', $root);
        $this->node('child', $lock);
        $this->node('b', $root);

        $lock->delete();

        static::assertSame(
            [
                'root'   => '1-8 L0 -',
                'locked' => '2-3 L1 root',
                'child'  => '4-5 L1 root',
                'b'      => '6-7 L1 root',
            ],
            $this->shape()
        );
    }

    #[Test]
    #[Group('K13')]
    public function aConditionOnTheDeleteLeavesALeafAlone(): void
    {
        $root = $this->node('root');
        $lock = $this->node('locked', $root);
        $this->node('b', $root);
        $before = $this->shape();

        $lock->delete();

        static::assertSame($before, $this->shape());
    }

    /**
     * What a model makes of its values on the way to the table is what gets there.
     */
    #[Test]
    #[Group('K13')]
    public function theValuesTheModelInsertsAreItsOwn(): void
    {
        $root = $this->node('root');
        $a    = $this->node(' a ', $root);

        static::assertSame(' a ', $a->title);
        static::assertSame(['root', 'a'], array_keys($this->shape()));
    }

    /**
     * A query for the row of the node with a condition of its own is not a delete of the node, and
     * neither is one for a node that is gone.
     */
    #[Test]
    #[Group('K13')]
    public function aDeleteByAQueryOfTheApplicationsMovesNoChildren(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $before = $this->shape();
        $query  = static fn() => $a->newQuery()->where('id', '=', $a->getKey());

        static::assertSame(0, $query()->where('title', 'someone else')->delete());
        static::assertSame($before, $this->shape());

        // One that finds the row goes past the tree, like any other query of the application's.
        DB::beginTransaction();
        static::assertSame(1, $query()->where('title', 'a')->delete());
        static::assertSame(array_replace(array_diff_key($before, ['a' => 1]), ['a1' => '3-4 L2 ?']), $this->shape());
        DB::rollBack();

        $a->delete();
        static::assertSame(0, $query()->delete());
        static::assertSame(
            [
                'root' => '1-4 L0 -',
                'a1'   => '2-3 L1 root',
            ],
            $this->shape()
        );
    }
}
