<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\VetoCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Repair on a soft-deleting model: a trashed node keeps its place, so whatever makes room in the
 * tree has to move it along with the rest.
 */
class RepairSoftDeleteTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<VetoCategory>
     */
    protected static function modelClass(): string
    {
        return VetoCategory::class;
    }

    /**
     * root -> a -> a1, and a trashed node after `a`; then `a2` written into `a` with no room made.
     */
    private function crampedBranch(): VetoCategory
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $this->node('gone', $root)->delete();

        static::model()->getConnection()->table('veto_categories')->insert(
            [
                'title'     => 'a2',
                'lft'       => 4,
                'rgt'       => 5,
                'lvl'       => 2,
                'parent_id' => $a->getKey(),
            ]
        );

        return $this->fresh($a);
    }

    #[Test]
    #[Group('F33')]
    #[Group('fixes')]
    public function growingABranchMovesTheTrashedNodesAfterIt(): void
    {
        $a = $this->crampedBranch();

        VetoCategory::query()->fixSubTree($a);

        static::assertSame(
            [
                'root' => '1-10 L0 -',
                'a'    => '2-7 L1 root',
                'a1'   => '3-4 L2 a',
                'gone' => '8-9 L1 root trashed',
                'a2'   => '5-6 L2 a',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }

    /**
     * PHP 8.5 deprecates null as an array key, which is what grouping the roots relied on. The
     * framework swallows the notice, so it has to be asked for.
     */
    #[Test]
    #[Group('F34')]
    #[Group('fixes')]
    public function repairRaisesNoDeprecations(): void
    {
        $a = $this->crampedBranch();

        $raised = [];
        set_error_handler(
            static function (int $level, string $message, string $file) use (&$raised): bool {
                if (str_contains($file, '/src/') && !str_contains($file, '/vendor/')) {
                    $raised[] = $message;
                }

                return true;
            },
            (E_DEPRECATED | E_USER_DEPRECATED)
        );

        try {
            VetoCategory::query()->fixSubTree($a);
            VetoCategory::fixTree();
        } finally {
            restore_error_handler();
        }

        static::assertSame([], array_unique($raised));
        $this->assertHealthy();
    }
}
