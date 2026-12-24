<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\CascadingCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The package lifts the children to the parent from a `deleting` listener of its own. The ones a
 * model registers in `booted()` come after it; a listener that has to see the children where they
 * are, or to veto the delete, goes to `booting()`, as `docs/ManagingNodes.md` says.
 */
class CascadingDeleteTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<CascadingCategory>
     */
    protected static function modelClass(): string
    {
        return CascadingCategory::class;
    }

    protected function tearDown(): void
    {
        CascadingCategory::$veto = false;

        parent::tearDown();
    }

    #[Test]
    public function aVetoLeavesTheChildrenWhereTheyAre(): void
    {
        $a = $this->node('a', $this->node('root'));
        $this->node('a1', $a);
        $before = $this->shape();

        CascadingCategory::$veto = true;
        static::assertFalse($a->delete());

        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K10')]
    public function aCascadeTakesTheWholeBranch(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a2', $this->node('a1', $a));
        $this->node('a3', $a);
        $this->node('b', $root);

        $this->fresh($a)->delete();

        static::assertSame(['root' => '1-4 L0 -', 'b' => '2-3 L1 root'], $this->shape());
        $this->assertHealthy();
    }
}
