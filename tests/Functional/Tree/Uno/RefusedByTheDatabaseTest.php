<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Closure;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A constraint of the application's own turns a write down, with no transaction around it.
 * Whatever the tree had been prepared for is taken back.
 */
class RefusedByTheDatabaseTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, Category> root -> a (-> a1 (-> a2), a3), b
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $a2   = $this->node('a2', $a1);
        $a3   = $this->node('a3', $a);
        $b    = $this->node('b', $root);

        Schema::table('categories', static fn(Blueprint $table) => $table->unique('title'));

        return array_map(fn(Category $node) => $this->fresh($node), compact('root', 'a', 'a1', 'a2', 'a3', 'b'));
    }

    private function assertRefused(Closure $write): void
    {
        try {
            $write();
        } catch (QueryException) {
            return;
        }

        static::fail('The database should have refused it.');
    }

    /**
     * Eloquent takes the refusal for an answer: the row is there already. The caller sees no error.
     */
    #[Test]
    #[Group('K15')]
    #[Group('F60')]
    #[Group('fixes')]
    public function createOrFirstThatFindsTheNodeLeavesNoRoom(): void
    {
        ['root' => $root] = $this->tree();
        $before           = $this->shape();

        $found = $root->children()->createOrFirst(['title' => 'b']);

        static::assertFalse($found->wasRecentlyCreated);
        static::assertSame($before, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K15')]
    #[Group('F60')]
    #[Group('fixes')]
    #[TestWith(['appendTo'])]
    #[TestWith(['prependTo'])]
    #[TestWith(['insertBefore'])]
    #[TestWith(['insertAfter'])]
    public function aRefusedNodeLeavesNoRoom(string $method): void
    {
        ['a1' => $a1] = $this->tree();
        $before       = $this->shape();
        $node         = static::model(['title' => 'b'])->$method($a1);

        $this->assertRefused(static fn() => $node->save());
        static::assertSame($before, $this->shape());

        // The object is good for another try.
        $node->fill(['title' => 'new'])->save();
        $this->assertHealthy();
    }

    /**
     * The transaction is of no use to anybody by then, and the error is the one of the insert.
     */
    #[Test]
    #[Group('K15')]
    public function aTransactionIsLeftToWhoeverOpenedIt(): void
    {
        ['a' => $a] = $this->tree();
        $before     = $this->shape();

        try {
            DB::transaction(static fn() => static::model(['title' => 'b'])->appendTo($a)->save());
            static::fail('The title is taken.');
        } catch (QueryException $e) {
            static::assertStringContainsString('categories_title_unique', $e->getMessage());
        }

        static::assertSame($before, $this->shape());
    }

    private function goodsIn(Category $node): void
    {
        Schema::create(
            'goods',
            static function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            }
        );
        DB::table('goods')->insert(['category_id' => $node->getKey()]);
    }

    /**
     * There are goods in the category, so it stays. Its children had left for its parent.
     */
    #[Test]
    #[Group('K15')]
    #[Group('F61')]
    #[Group('fixes')]
    #[TestWith(['a'])]
    #[TestWith(['a1'])]
    #[TestWith(['b'])]
    public function aRefusedDeleteLeavesTheChildrenWhereTheyWere(string $title): void
    {
        $node   = $this->tree()[$title];
        $before = $this->shape();
        $this->goodsIn($node);
        $children = $node->children->pluck('title')->all();

        // Listeners look at the children, and what they have loaded stays on the node.
        Category::deleting(
            static function (Category $node) {
                $node->children->count();
            }
        );

        $this->assertRefused(static fn() => $node->delete());

        static::assertSame($before, $this->shape());
        static::assertSame($children, $node->children->pluck('title')->all());
        static::assertSame($this->fresh($node)->rightValue(), $node->rightValue());
        static::assertTrue($node->exists);
        $this->assertHealthy();

        // And the object knows where it is.
        DB::table('goods')->delete();
        $node->delete();
        $this->assertHealthy();
        unset($before[$title]);
        static::assertSame(array_keys($before), array_keys($this->shape()));
    }

    #[Test]
    #[Group('K15')]
    public function aRefusedBranchStays(): void
    {
        $nodes  = $this->tree();
        $before = $this->shape();
        $this->goodsIn($nodes['a2']);

        $this->assertRefused(static fn() => $nodes['a']->deleteWithChildren());
        static::assertSame($before, $this->shape());

        $this->assertRefused(static fn() => $nodes['a']->removeDescendants());
        static::assertSame($before, $this->shape());
    }
}
