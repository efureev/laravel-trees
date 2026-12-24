<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\VetoCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * What `deleteWithChildren()` leaves behind on the object it was called on. It used to stay
 * marked as a whole-subtree delete, so the next plain delete of the same object skipped lifting
 * the children, and it went on claiming to be neither deleted nor trashed.
 */
class DeleteWithChildrenStateTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<VetoCategory>
     */
    protected static function modelClass(): string
    {
        return VetoCategory::class;
    }

    public function setUp(): void
    {
        parent::setUp();

        VetoCategory::$veto = false;
    }

    protected function tearDown(): void
    {
        VetoCategory::$veto = false;

        parent::tearDown();
    }

    /**
     * root -> branch -> leaf
     */
    private function branch(): VetoCategory
    {
        $branch = $this->node('branch', $this->node('root'));
        $this->node('leaf', $branch);

        return $this->fresh($branch);
    }

    #[Test]
    #[Group('F21')]
    #[Group('fixes')]
    public function aVetoedSubtreeDeleteDoesNotTurnTheNextDeleteIntoOne(): void
    {
        $branch = $this->branch();

        VetoCategory::$veto = true;
        static::assertFalse($branch->deleteWithChildren());
        VetoCategory::$veto = false;

        $branch->forceDelete();

        static::assertSame(
            [
                'root' => '1-4 L0 -',
                'leaf' => '2-3 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F21')]
    #[Group('fixes')]
    public function aSoftDeletedSubtreeKeepsItsChildrenWhenTheNodeIsPurged(): void
    {
        $branch = $this->branch();

        $branch->deleteWithChildren(false);
        $branch->forceDelete();

        static::assertSame(
            [
                'root' => '1-4 L0 -',
                'leaf' => '2-3 L1 root trashed',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F22')]
    #[Group('fixes')]
    public function theNodeKnowsItIsTrashedAndCanBeRestored(): void
    {
        $branch = $this->branch();

        $branch->deleteWithChildren(false);

        static::assertTrue($branch->trashed());
        static::assertTrue($branch->exists);
        static::assertEquals($this->fresh($branch)->deleted_at, $branch->deleted_at);

        $branch->restore();

        static::assertSame('2-5 L1 root', $this->shape()['branch']);
        static::assertSame('3-4 L2 branch trashed', $this->shape()['leaf']);
    }

    #[Test]
    #[Group('F22')]
    #[Group('fixes')]
    public function theNodeKnowsItIsGone(): void
    {
        $branch = $this->branch();

        $branch->deleteWithChildren();

        static::assertFalse($branch->exists);
        static::assertFalse($branch->isForceDeleting());
        static::assertSame(['root' => '1-2 L0 -'], $this->shape());
    }

    #[Test]
    #[Group('F22')]
    #[Group('fixes')]
    public function aRestoredNodeKnowsItIsNotTrashed(): void
    {
        $branch = $this->branch();
        $branch->deleteWithChildren(false);

        $branch->restoreWithDescendants();
        static::assertFalse($branch->trashed());

        $branch->delete();
        $branch->restoreWithParents();
        static::assertFalse($branch->trashed());

        $this->assertHealthy();
    }

    /**
     * The bounds in memory pick what a restore brings back, so they have to be the current ones.
     */
    #[Test]
    #[Group('F23')]
    #[Group('fixes')]
    public function aStaleNodeRestoresItsOwnSubtree(): void
    {
        $branch = $this->branch();
        $branch->deleteWithChildren(false);

        foreach (['y', 'x'] as $title) {
            static::model(['title' => $title])->prependTo(VetoCategory::query()->root()->first())->save();
        }

        $branch->restoreWithDescendants();

        static::assertSame(
            [
                'root'   => '1-10 L0 -',
                'branch' => '6-9 L1 root',
                'leaf'   => '7-8 L2 branch',
                'y'      => '4-5 L1 root',
                'x'      => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * A trashed sibling keeps its place in the numbering, not in the list a user reorders.
     */
    #[Test]
    #[Group('F24')]
    #[Group('fixes')]
    public function aNodeStepsOverATrashedSibling(): void
    {
        $root = $this->node('root');
        $this->node('a', $root);
        $gone = $this->node('gone', $root);
        $b    = $this->node('b', $root);

        $this->fresh($gone)->delete();

        static::assertTrue($this->fresh($b)->up());
        static::assertSame(
            [
                'b',
                'a',
            ],
            $root->children()->pluck('title')->all()
        );

        static::assertTrue($this->fresh($b)->down());
        static::assertSame(
            [
                'a',
                'b',
            ],
            $root->children()->pluck('title')->all()
        );
        static::assertFalse($this->fresh($b)->down());
        $this->assertHealthy();
    }
}
