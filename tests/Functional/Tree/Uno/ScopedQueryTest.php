<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\ScopedCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * `getScopeAttributes()` returns an empty list in the package, so `applyNestedSetScope()` always
 * returned early. A model can return column names from it, and every query the package builds
 * then carries them.
 */
class ScopedQueryTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<ScopedCategory>
     */
    protected static function modelClass(): string
    {
        return ScopedCategory::class;
    }

    #[Test]
    #[Group('K08')]
    public function theScopeAttributeReachesTheQuery(): void
    {
        /** @var ScopedCategory $root */
        $root       = static::model(['title' => 'root']);
        $root->path = ['tenant-a'];
        $root->makeRoot()->save();

        $sql = $root->refresh()->newNestedSetQuery()->toSql();

        static::assertStringContainsString('"scoped_categories"."path"', $sql);
    }

    #[Test]
    public function theTableCanBeOverriddenForTheScope(): void
    {
        /** @var ScopedCategory $root */
        $root       = static::model(['title' => 'root']);
        $root->path = ['tenant-a'];
        $root->makeRoot()->save();

        $sql = $root->refresh()->newNestedSetQuery('aliased')->toSql();

        static::assertStringContainsString('"aliased"."path"', $sql);
    }

    /**
     * The scope attribute may be filled in by a `creating` listener, after the package looked for
     * the parent. The parent is found by its key alone.
     */
    #[Test]
    #[Group('K08')]
    public function aNodeIsCreatedByParentIdBeforeItsScopeIsFilledIn(): void
    {
        $root = new ScopedCategory(['title' => 'root', 'path' => 'x']);
        $root->makeRoot()->save();

        ScopedCategory::creating(
            static function (ScopedCategory $node) {
                $node->path ??= 'x';
            }
        );

        $node = $root->children()->create(['title' => 'node']);

        static::assertSame([2, 3], [$node->leftValue(), $node->rightValue()]);
        static::assertSame('x', $node->path);
    }

    #[Test]
    #[Group('K08')]
    public function theScopeAttributeReachesAnEagerLoad(): void
    {
        $root       = new ScopedCategory(['title' => 'root']);
        $root->path = ['tenant-a'];
        $root->makeRoot()->save();

        foreach (['descendants', 'ancestors'] as $relation) {
            $log = $root->getConnection()->pretend(static fn() => $root->load($relation));

            static::assertCount(1, $log);
            static::assertStringContainsString('"scoped_categories"."path" =', $log[0]['query']);
        }
    }
}
