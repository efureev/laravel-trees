<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\ArchivedMultiCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A trashed tree still occupies its id. The generator read the highest id among the living only,
 * so the tree created next moved in with the trashed one.
 */
class TrashedTreeIdTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<ArchivedMultiCategory>
     */
    protected static function modelClass(): string
    {
        return ArchivedMultiCategory::class;
    }

    #[Test]
    #[Group('F19')]
    #[Group('fixes')]
    public function aNewTreeDoesNotTakeTheIdOfATrashedOne(): void
    {
        $this->node('one');
        $this->node('two')->delete();
        $this->node('three');

        static::assertSame(
            [
                'one'   => 't1 1-2 L0 -',
                'two'   => 't2 1-2 L0 - trashed',
                'three' => 't3 1-2 L0 -',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * What a scheduled prune does. The root comes first and has no parent to hand its trashed
     * children to, but they are on the list too.
     */
    #[Test]
    public function aTrashedTreeIsPurgedNodeByNode(): void
    {
        $root = $this->node('root');
        $this->node('leaf', $this->node('mid', $root));
        $this->node('mid 2', $root);
        $this->node('other');

        $this->fresh($root)->deleteWithChildren(false);

        ArchivedMultiCategory::onlyTrashed()->orderBy('id')->get()->each->forceDelete();

        static::assertSame(['other' => 't2 1-2 L0 -'], $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('F25')]
    #[Group('fixes')]
    public function aLivingRootIsNotPurgedFromUnderItsTrashedChildren(): void
    {
        $root = $this->node('root');
        $this->node('gone', $root)->delete();
        $before = $this->shape();

        try {
            $this->fresh($root)->forceDelete();
            static::fail('The trashed child would be left without a parent.');
        } catch (Exception) {
            static::assertSame($before, $this->shape());
        }
    }

    /**
     * `forceDelete()` raises a flag that Eloquent lowers when the delete is over, and a delete that
     * throws never is. The row went for good the next time.
     */
    #[Test]
    #[Group('F54')]
    #[Group('fixes')]
    public function aRootThatCouldNotBePurgedCanStillBeTrashed(): void
    {
        $root = $this->node('root');
        $leaf = $this->node('leaf', $root);

        try {
            $root->forceDelete();
            static::fail('The root has a child.');
        } catch (Exception) {
        }

        $leaf->forceDelete();
        $root->delete();

        static::assertSame(['root' => 't1 1-2 L0 - trashed'], $this->shape());
    }
}
