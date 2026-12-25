<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional;

use Fureev\Trees\Collection;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\models\v5\Category;
use Fureev\Trees\Tests\models\v5\NonTreeModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The guards `Collection` opens each of its methods with: nothing to do, already done, or not a
 * tree at all. Each is a plain early return, and none of them ran.
 */
class CollectionEdgeCasesTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    #[Test]
    public function anEmptyCollectionPassesThroughEveryMethod(): void
    {
        $collection = new Collection();

        static::assertSame($collection, $collection->toTree());
        static::assertSame($collection, $collection->linkNodes());

        $collection->fillMissingIntermediateNodes();

        static::assertTrue($collection->isEmpty());
    }

    #[Test]
    public function toTreeIsIdempotent(): void
    {
        /** @var Category $root */
        $root = static::model(['title' => 'root']);
        $root->makeRoot()->save();

        /** @var Category $child */
        $child = static::model(['title' => 'child']);
        $child->appendTo($root->refresh())->save();

        $tree = Category::query()->defaultOrder()->get()->toTree();

        // The second call finds the work already done and hands the same collection back.
        static::assertSame($tree, $tree->toTree());
        static::assertCount(1, $tree);
    }

    #[Test]
    public function linkNodesIsIdempotent(): void
    {
        /** @var Category $root */
        $root = static::model(['title' => 'root']);
        $root->makeRoot()->save();

        $collection = Category::query()->defaultOrder()->get()->linkNodes();

        static::assertSame($collection, $collection->linkNodes());
    }

    #[Test]
    public function aCollectionOfSomethingElseIsRefused(): void
    {
        $collection = new Collection([new NonTreeModel()]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Model should be a Tree Node');

        $collection->linkNodes();
    }

    /**
     * Breadcrumbs fetch the ancestors that are missing. On a collection linked beforehand those
     * joined the list without being linked, so the path stopped at its first node.
     */
    #[Test]
    #[Group('F40')]
    #[Group('fixes')]
    public function breadcrumbsLinkTheNodesTheyFetched(): void
    {
        /** @var Category $root */
        $root = static::model(['title' => 'root']);
        $root->makeRoot()->save();

        /** @var Category $child */
        $child = static::model(['title' => 'child']);
        $child->appendTo($root->refresh())->save();

        $path = Category::query()->whereKey($child->getKey())->get()->linkNodes()->toBreadcrumbs();

        static::assertSame(['root'], $path->pluck('title')->all());
        static::assertTrue($path->first()->relationLoaded('children'));
        static::assertSame(['child'], $path->first()->children->pluck('title')->all());
    }

    /**
     * Once linked, a collection took itself for linked whatever was put into it afterwards.
     */
    #[Test]
    #[Group('F63')]
    #[Group('fixes')]
    public function nodesThatCameOrWentAreLinkedAnew(): void
    {
        $this->chain();

        $collection = Category::query()->where('title', '<>', 'leaf')->defaultOrder()->get()->linkNodes();
        $collection->push(Category::query()->where('title', 'leaf')->sole());

        $tree = $collection->toTree();
        static::assertSame(['leaf'], $tree->sole()->children->sole()->children->pluck('title')->all());

        $collection->pop();
        $collection->linkNodes();
        static::assertCount(0, $collection->last()->children);
    }

    /**
     * `toTree()` leaves the parents alone unless told otherwise, and that settled it for good.
     */
    #[Test]
    #[Group('F63')]
    #[Group('fixes')]
    public function parentsAreLinkedWhenTheyAreAskedForLater(): void
    {
        $this->chain();
        $collection = Category::query()->defaultOrder()->get();
        $collection->toTree();
        static::assertFalse($collection->last()->relationLoaded('parent'));

        $collection->linkNodes();
        static::assertTrue($collection->last()->relationLoaded('parent'));
        static::assertSame($collection->get(1), $collection->last()->parent);

        // And they stay linked: the next call has nothing to add.
        $collection->last()->unsetRelation('parent');
        $collection->linkNodes(false);
        $collection->linkNodes();
        static::assertFalse($collection->last()->relationLoaded('parent'));
    }

    /**
     * root -> branch -> leaf
     */
    private function chain(): void
    {
        $root = static::createRoot('root');

        /** @var Category $branch */
        $branch = static::model(['title' => 'branch']);
        $branch->appendTo($root)->save();

        static::model(['title' => 'leaf'])->appendTo($branch)->save();
    }

    /**
     * An empty string out of a form is not the absence of a parent.
     */
    #[Test]
    public function onlyNullAsksForTheRoots(): void
    {
        static::model(['title' => 'root'])->makeRoot()->save();
        $all = static fn() => Category::query()->get();

        static::assertCount(1, $all()->toTree());
        static::assertCount(0, $all()->toTree(''));
        static::assertCount(0, $all()->toTree(0));
    }

    /**
     * A search finds nodes in no order to speak of. What is fetched for them goes to the end, in the
     * order of the tree; the order of what was there is the caller's. Backs docs/Collections.md.
     */
    #[Test]
    public function whatIsMissingComesInTreeOrderAndTheRestStaysPut(): void
    {
        $root = static::model(['title' => 'root']);
        $root->makeRoot()->save();
        $b = static::model(['title' => 'b']);
        $b->appendTo($root)->save();
        static::model(['title' => 'b1'])->appendTo($b)->save();
        // Later in the table, and ahead of the others in the tree.
        $a = static::model(['title' => 'a']);
        $a->prependTo($root)->save();
        static::model(['title' => 'a1'])->appendTo($a)->save();

        $titles = static fn(iterable $nodes) => collect($nodes)->pluck('title')->all();
        $found  = Category::query()->whereIn('title', ['root', 'b1', 'a1'])->orderBy('id')->get();
        $found->fillMissingIntermediateNodes();

        static::assertSame(['root', 'b1', 'a1', 'a', 'b'], $titles($found));
        static::assertSame(['a', 'b'], $titles($found->toTree()->first()->children));

        $found = Category::query()->whereIn('title', ['root', 'b', 'a1'])->orderBy('id')->get();
        $found->fillMissingIntermediateNodes();

        static::assertSame(['b', 'a'], $titles($found->toTree()->first()->children));
        static::assertSame(['a', 'b'], $titles($found->sortBy('lft')->toTree()->first()->children));
    }

    #[Test]
    public function aLinkedRootIsNotAskedForItsParent(): void
    {
        static::model(['title' => 'root'])->makeRoot()->save();
        $root = Category::query()->get()->linkNodes()->first();

        $root->getConnection()->flushQueryLog();

        static::assertNull($root->parent);
        static::assertSame([], $root->getConnection()->getQueryLog());
    }
}
