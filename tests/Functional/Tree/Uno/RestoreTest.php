<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\ArchivedCategory;
use Fureev\Trees\Tests\models\v5\CustomRestoreCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Backs docs/SoftDeletes.md. The restore helpers had no coverage at all, so nothing could be
 * written about them without first pinning what they do.
 */
class RestoreTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<ArchivedCategory>
     */
    protected static function modelClass(): string
    {
        return ArchivedCategory::class;
    }

    /**
     * root -> mid -> sub -> leaf. The root stays alive throughout: a single tree refuses to
     * delete its root at all.
     *
     * @return array<string, ArchivedCategory>
     */
    private function buildChain(): array
    {
        /** @var ArchivedCategory $root */
        $root = static::model(['title' => 'root node']);
        $root->makeRoot()->save();

        /** @var ArchivedCategory $mid */
        $mid = static::model(['title' => 'mid']);
        $mid->appendTo($root)->save();

        /** @var ArchivedCategory $sub */
        $sub = static::model(['title' => 'sub']);
        $sub->appendTo($mid->refresh())->save();

        /** @var ArchivedCategory $leaf */
        $leaf = static::model(['title' => 'leaf']);
        $leaf->appendTo($sub->refresh())->save();

        return [
            'root' => $root->refresh(),
            'mid'  => $mid->refresh(),
            'sub'  => $sub->refresh(),
            'leaf' => $leaf->refresh(),
        ];
    }

    /**
     * Backs docs/SoftDeletes.md: a plain restore brings back that node alone, and its place in
     * the tree is exactly where it was, because soft deleting never renumbered anything.
     */
    #[Test]
    public function plainRestoreBringsBackOnlyTheNode(): void
    {
        $nodes  = $this->buildChain();
        $bounds = [
            $nodes['leaf']->leftValue(),
            $nodes['leaf']->rightValue(),
        ];

        $nodes['leaf']->delete();
        static::assertSame(3, ArchivedCategory::query()->count());

        ArchivedCategory::withTrashed()->find($nodes['leaf']->getKey())->restore();

        $restored = $nodes['leaf']->refresh();

        static::assertSame(4, ArchivedCategory::query()->count());
        static::assertSame(
            $bounds,
            [
                $restored->leftValue(),
                $restored->rightValue(),
            ]
        );
        static::assertSame($nodes['sub']->getKey(), $restored->parentValue());
    }

    /**
     * Backs docs/SoftDeletes.md: restoreWithParents() brings the node back together with every
     * ancestor above it, so it is reachable from the root again.
     */
    #[Test]
    public function restoreWithParentsBringsBackTheWholeChain(): void
    {
        $nodes = $this->buildChain();

        $nodes['leaf']->delete();
        $nodes['sub']->refresh()->delete();
        $nodes['mid']->refresh()->delete();

        // Only the root is left standing.
        static::assertSame(1, ArchivedCategory::query()->count());

        ArchivedCategory::withTrashed()
            ->find($nodes['leaf']->getKey())
            ->restoreWithParents();

        // The node and every ancestor above it are back.
        static::assertSame(4, ArchivedCategory::query()->count());
    }

    /**
     * Backs docs/SoftDeletes.md: restoreWithDescendants() brings the node back together with
     * everything beneath it.
     */
    #[Test]
    public function restoreWithDescendantsBringsBackTheSubtree(): void
    {
        $nodes = $this->buildChain();

        $nodes['leaf']->delete();
        $nodes['sub']->refresh()->delete();

        static::assertSame(2, ArchivedCategory::query()->count());

        ArchivedCategory::withTrashed()
            ->find($nodes['sub']->getKey())
            ->restoreWithDescendants();

        // The node and everything beneath it are back.
        static::assertSame(4, ArchivedCategory::query()->count());
    }
    /**
     * The trait declares two static closures and never assigns them, which reads as dead code
     * from inside the package. A model using the trait can assign them — that is what
     * `protected static` is for — and the restore routines then defer to whatever it set.
     */
    #[Test]
    #[Group('K06')]
    public function theRestoreRoutinesCanBeReplacedByTheModel(): void
    {
        $calls = [];

        CustomRestoreCategory::useCustomRestore(
            static function ($model, $deletedAt) use (&$calls) {
                $calls[] = [
                    'parents',
                    $model->getKey(),
                    $deletedAt,
                ];

                return 'parents replaced';
            },
            static function ($model, $deletedAt) use (&$calls) {
                $calls[] = [
                    'descendants',
                    $model->getKey(),
                    $deletedAt,
                ];

                return 'descendants replaced';
            }
        );

        try {
            /** @var CustomRestoreCategory $root */
            $root = CustomRestoreCategory::make(['title' => 'root']);
            $root->makeRoot()->save();

            $root = $root->refresh();

            static::assertSame('parents replaced', $root->restoreWithParents());
            static::assertSame('descendants replaced', $root->restoreWithDescendants());

            static::assertSame(
                [
                    [
                        'parents',
                        $root->getKey(),
                        null,
                    ],
                    [
                        'descendants',
                        $root->getKey(),
                        null,
                    ],
                ],
                $calls
            );
        } finally {
            CustomRestoreCategory::useCustomRestore();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function restores(): array
    {
        return [
            'upwards'   => [
                'restoreWithParents',
                'mid',
            ],
            'downwards' => [
                'restoreWithDescendants',
                'leaf',
            ],
        ];
    }

    /**
     * The rows are brought back by a query, and the object has to end up as if by `restore()`.
     */
    #[Test]
    #[Group('K24')]
    #[DataProvider('restores')]
    public function aRestoredObjectIsAsGoodAsAReadOne(string $restore, string $other): void
    {
        $nodes = $this->buildChain();
        $sub   = $nodes['sub'];
        $nodes['mid']->deleteWithChildren(false);

        $heard = [];
        ArchivedCategory::restored(
            static function () use (&$heard) {
                $heard[] = 'first';

                return 'an answer that is not null';
            }
        );
        ArchivedCategory::restored(
            static function () use (&$heard) {
                $heard[] = 'second';
            }
        );

        static::assertNull($sub->$restore('2999-01-01 00:00:00'));
        static::assertCount(1, ArchivedCategory::all());

        $heard = [];
        static::assertSame($sub->getKey(), $sub->$restore());
        static::assertSame(['first', 'second'], $heard);
        static::assertTrue($sub->exists);
        static::assertFalse($sub->trashed());
        static::assertFalse($nodes[$other]->refresh()->trashed());

        $sub->update(['title' => 'renamed']);
        static::assertSame(4, ArchivedCategory::withTrashed()->count());
        static::assertSame('renamed', $sub->fresh()->title);
    }

    /**
     * A restore brings the node back to where it was. A move that was asked for and not saved is
     * dropped, rather than made on the way.
     */
    #[Test]
    #[Group('K24')]
    public function aRestoreMovesNothing(): void
    {
        $nodes = $this->buildChain();
        $nodes['leaf']->delete();

        $nodes['leaf']->appendTo($nodes['root'])->restore();

        static::assertFalse($nodes['leaf']->trashed());
        static::assertSame($nodes['sub']->getKey(), $nodes['leaf']->fresh()->parentValue());

        $nodes['leaf']->save();
        static::assertSame($nodes['sub']->getKey(), $nodes['leaf']->fresh()->parentValue());
    }

    /**
     * What a listener returns is an answer to the question that comes before the delete, not to the
     * news after it.
     */
    #[Test]
    #[Group('K24')]
    public function everyListenerHearsOfADeletedBranch(): void
    {
        $nodes = $this->buildChain();
        $heard = 0;

        foreach ([1, 2] as $answer) {
            ArchivedCategory::deleted(
                static function () use (&$heard, $answer) {
                    $heard++;

                    return $answer;
                }
            );
        }

        $nodes['mid']->deleteWithChildren(false);

        static::assertSame(2, $heard);
    }
}
