<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Multi;

use Closure;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\AnyWayWrittenCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Where a node goes, how the model writes its row and what a listener does meanwhile are three things
 * that applications combine as they like. Each is harmless on its own, so here they meet each other.
 */
class ListenerCombinationsTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * What docs/Limitations.md says of a model that writes its row past the query builder: by the time
     * the package sees the row, it does not tell any more where the node was.
     */
    private const array BEYOND_REACH = [
        'gives it another parent' => ['setTree'],
        'gives it the one it had' => ['setTree'],
        'moves it elsewhere'      => ['setTree'],
        'answers to saving'       => ['setTree'],
    ];

    /**
     * @return class-string<AnyWayWrittenCategory>
     */
    protected static function modelClass(): string
    {
        return AnyWayWrittenCategory::class;
    }

    protected function tearDown(): void
    {
        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::PLAIN;
        AnyWayWrittenCategory::$early = null;

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, bool, Closure, list<string>}>
     */
    public static function combinations(): array
    {
        $listeners = [
            'gives it another parent' => static function (AnyWayWrittenCategory $node, array $ids) {
                $node->parent_id = $ids['x'];
            },
            'gives it the one it had' => static function (AnyWayWrittenCategory $node, array $ids) {
                $node->parent_id = $ids['root'];
            },
            'makes it a root'         => static function (AnyWayWrittenCategory $node) {
                $node->parent_id = null;
            },
            'moves it elsewhere'      => static function (AnyWayWrittenCategory $node, array $ids) {
                self::find($ids['b'])->appendTo(self::find($ids['x']))->save();
            },
            'moves it to the front'   => static function (AnyWayWrittenCategory $node, array $ids) {
                self::find($ids['b'])->prependTo(self::find($ids['root']))->save();
            },
            'adds a node ahead of it' => static function (AnyWayWrittenCategory $node, array $ids) {
                static::model(['title' => 'new'])->prependTo(self::find($ids['root']))->save();
            },
            'starts a tree'           => static function () {
                static::model(['title' => 'new'])->makeRoot()->save();
            },
            'answers to updating'     => static fn() => 'an-answer',
            'answers to saving'       => static fn() => 'an-answer',
        ];

        $cases = [];

        foreach ($listeners as $what => $listener) {
            foreach ([true, false] as $isEarly) {
                foreach (['PLAIN', 'COUNTER_FIRST', 'COUNTER', 'OWN'] as $write) {
                    $isOwn       = in_array($write, ['COUNTER', 'OWN'], true);
                    $beyondReach = ($isOwn ? (self::BEYOND_REACH[$what] ?? []) : []);

                    $cases[sprintf('%s, %s, %s', $what, $isEarly ? 'ahead' : 'after', $write)] = [
                        constant(AnyWayWrittenCategory::class . "::$write"),
                        $what === 'answers to saving' ? 'saving' : 'updating',
                        $isEarly,
                        $listener,
                        $beyondReach,
                    ];
                }
            }
        }

        return $cases;
    }

    private static function find(int $id): AnyWayWrittenCategory
    {
        return AnyWayWrittenCategory::query()->findOrFail($id);
    }

    /**
     * @return array<string, Closure(AnyWayWrittenCategory, array<string, int>): mixed>
     */
    private static function moves(): array
    {
        return [
            'appendTo'       => static fn($b, $ids) => $b->appendTo(self::find($ids['a']))->save(),
            'appendTo there' => static fn($b, $ids) => $b->appendTo(self::find($ids['x']))->save(),
            'prependTo'      => static fn($b, $ids) => $b->prependTo(self::find($ids['root']))->save(),
            'insertAfter'    => static fn($b, $ids) => $b->insertAfter(self::find($ids['c']))->forceSave(),
            'beside itself'  => static fn($b, $ids) => $b->insertBefore(self::find($ids['b']))->forceSave(),
            'up'             => static fn($b) => $b->up(),
            'makeRoot'       => static fn($b) => $b->makeRoot()->save(),
            'setTree'        => static fn($b) => $b->setTree(70)->makeRoot()->save(),
            'by the column'  => static function ($b, $ids) {
                $b->parent_id = $ids['a'];
                $b->save();
            },
            'nowhere'        => static fn($b) => $b->save(),
            'by force'       => static fn($b) => $b->forceSave(),
        ];
    }

    /**
     * @param Closure(AnyWayWrittenCategory, array<string, int>): mixed $listener
     * @param list<string>                                             $beyondReach
     */
    #[Test]
    #[Group('K30')]
    #[DataProvider('combinations')]
    public function theTreeIsSoundWhateverComesTogether(
        string $write,
        string $event,
        bool $isEarly,
        Closure $listener,
        array $beyondReach
    ): void {
        $root = $this->node('root');
        $ids  = ['root' => $root->getKey()];

        $tree = [
            'a'     => 'root',
            'b'     => 'root',
            'b1'    => 'b',
            'c'     => 'root',
            'other' => null,
            'x'     => 'other',
        ];

        foreach ($tree as $title => $parent) {
            $ids[$title] = $this->node($title, $parent === null ? null : self::find($ids[$parent]))->getKey();
        }

        Schema::table('categories_multi', static fn(Blueprint $table) => $table->integer('version')->default(0));

        $isHeard = false;
        $once    = static function (AnyWayWrittenCategory $node) use (&$isHeard, $listener, $ids) {
            if ($isHeard || $node->getRawOriginal('id') !== $ids['b']) {
                return null;
            }

            $isHeard = true;

            return $listener($node, $ids);
        };

        if ($isEarly) {
            AnyWayWrittenCategory::$early = static fn(string $heard, AnyWayWrittenCategory $node) => $heard === $event
                ? $once($node)
                : null;
        } else {
            AnyWayWrittenCategory::$event($once);
        }

        foreach (array_diff_key(self::moves(), array_flip($beyondReach)) as $move => $go) {
            foreach ([false, true] as $isEdited) {
                DB::beginTransaction();

                AnyWayWrittenCategory::$write = $write;
                $isHeard = false;
                $node    = self::find($ids['b']);

                if ($isEdited) {
                    $node->title = 'edited';
                }

                try {
                    $go($node, $ids);
                } catch (Exception $e) {
                    // A tree of its own and the parent it had: the one rules the other out.
                    static::assertStringStartsWith('Can not change the tree of a node on its own', $e->getMessage());
                    static::assertSame('setTree', $move);
                    $this->assertSound($move);
                    DB::rollBack();

                    continue;
                }

                $this->assertSound("$move, " . ($isEdited ? 'edited' : 'as it was'));

                // The object is as good as before.
                $isHeard = true;
                $node->fill(['title' => 'again'])->save();
                $this->assertSound("$move, and saved again");

                DB::rollBack();
            }
        }
    }

    /**
     * The one who asks for a root gets a root, and the parent column says so.
     */
    #[Test]
    #[Group('K14')]
    #[Group('F79')]
    #[Group('fixes')]
    #[TestWith([null])]
    #[TestWith([7])]
    public function aParentGivenAheadOfThePackageDoesNotStayWithARoot(?int $tree): void
    {
        $node  = $this->node('node', $this->node('root'));
        $other = $this->node('other');
        $this->node('leaf', $node);
        $node = $this->fresh($node);

        AnyWayWrittenCategory::$early = static function (string $event, AnyWayWrittenCategory $node) use ($other) {
            if ($event === 'updating') {
                $node->parent_id = $other->getKey();
            }
        };

        if ($tree !== null) {
            $node->setTree($tree);
        }

        $node->makeRoot()->save();
        $tree ??= 3;

        static::assertSame(
            [
                'root'  => 't1 1-2 L0 -',
                'node'  => "t$tree 1-4 L0 -",
                'other' => 't2 1-2 L0 -',
                'leaf'  => "t$tree 2-3 L1 node",
            ],
            $this->shape()
        );
    }

    /**
     * The row is all there is to go by.
     */
    #[Test]
    #[Group('K30')]
    #[TestWith(['appendTo', 't2 2-5 L1 other'])]
    #[TestWith(['makeRoot', 't2 2-5 L1 other'])]
    #[TestWith([null, 't2 2-5 L1 other'])]
    public function aRowWrittenByTheModelItselfIsFollowedToTheParentItNames(?string $where, string $place): void
    {
        $root  = $this->node('root');
        $node  = $this->node('node', $root);
        $other = $this->node('other');
        $this->node('leaf', $node);
        $node = $this->fresh($node);

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        AnyWayWrittenCategory::updating(
            static function (AnyWayWrittenCategory $node) use ($other) {
                $node->parent_id = $other->getKey();
            }
        );

        match ($where) {
            'appendTo' => $node->appendTo($this->node('sibling', $this->fresh($root))),
            'makeRoot' => $node->makeRoot(),
            default    => $node->fill(['title' => 'node']),
        };
        $node->forceSave();

        static::assertSame($place, $this->shape()['node']);
        static::assertSame('t2 3-4 L2 node', $this->shape()['leaf']);
        $this->assertHealthy();
    }

    /**
     * Bounds are numbers, and numbers of one tree may well fit into those of another.
     */
    #[Test]
    #[Group('K30')]
    #[TestWith(['other', 't2 2-3 L1 other'])]
    #[TestWith(['before', 't1 3-4 L2 before'])]
    #[TestWith(['after', 't1 7-8 L2 after'])]
    #[TestWith(['root', 't1 8-9 L1 root'])]
    public function aRowIsNotTakenToLieWhereItsNumbersWouldFit(string $parent, string $place): void
    {
        $ids = ['root' => $this->node('root')->getKey()];

        foreach (['before' => 'root', 'middle' => 'root', 'node' => 'middle', 'after' => 'root'] as $title => $under) {
            $ids[$title] = $this->node($title, self::find($ids[$under]))->getKey();
        }

        $ids['other'] = $this->node('other')->getKey();

        // As wide as the first tree, and with a place where the node is there.
        if ($parent === 'other') {
            foreach (['o1', 'o2', 'o3', 'o4'] as $title) {
                $this->node($title, self::find($ids['other']));
            }

            static::model()->newQuery()->whereKey($ids['node'])->toBase()->update(['lvl' => 1]);
        }

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        AnyWayWrittenCategory::updating(
            static function (AnyWayWrittenCategory $node) use ($ids, $parent) {
                $node->parent_id = $ids[$parent];
            }
        );

        self::find($ids['node'])->fill(['title' => 'edited'])->save();

        static::assertSame($parent === 'other' ? 't2 10-11 L1 other' : $place, $this->shape()['edited']);
    }

    /**
     * Saved by force and with nowhere to go, a root keeps its tree and a node its place in the row.
     */
    #[Test]
    #[Group('K30')]
    #[TestWith(['root'])]
    #[TestWith(['first'])]
    #[TestWith(['inner'])]
    public function aRowThatIsInItsPlaceIsLeftThere(string $title): void
    {
        $root  = $this->node('root');
        $first = $this->node('first', $root);
        $this->node('last', $root);
        $inner = $this->node('inner', $first);
        $this->node('innermost', $first);
        $before = $this->shape();

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        $this->fresh(compact('root', 'first', 'inner')[$title])->forceSave();

        static::assertSame($before, $this->shape());
    }

    /**
     * It is too late to keep such a row from being written, but not to say so.
     */
    #[Test]
    #[Group('K30')]
    #[TestWith(['node', 'Can not move a node when the target node is same.'])]
    #[TestWith(['leaf', 'Can not move a node when the target node is child.'])]
    public function aRowThatNamesAnImpossibleParentIsReported(string $parent, string $message): void
    {
        $node = $this->node('node', $this->node('root'));
        $ids  = [
            'node' => $node->getKey(),
            'leaf' => $this->node('leaf', $node)->getKey(),
        ];
        $node = $this->fresh($node);

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        AnyWayWrittenCategory::updating(
            static function (AnyWayWrittenCategory $node) use ($ids, $parent) {
                $node->parent_id = $ids[$parent];
            }
        );

        $this->expectException(Exception::class);
        $this->expectExceptionMessage($message);

        $node->fill(['title' => 'edited'])->save();
    }

    /**
     * A listener ahead of the package's has kept the place from being worked out, checks included.
     */
    #[Test]
    #[Group('K30')]
    public function aPlaceBesideARootIsRefusedAllTheSame(): void
    {
        $node  = $this->node('node', $this->node('root'));
        $other = $this->node('other');

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        AnyWayWrittenCategory::$early = static fn(string $event) => $event === 'updating' ? 'an-answer' : null;

        $this->expectException(UniqueRootException::class);

        $node->insertAfter($other)->save();
    }

    /**
     * A tree that is broken already is for `fixTree()` to mend, and a new title is no reason to move
     * anything, or to refuse.
     *
     * @param array<string, int> $broken
     */
    #[Test]
    #[Group('K30')]
    #[TestWith([['parent_id' => 999]])]
    #[TestWith([['lvl' => 5]])]
    public function aNewTitleMovesNothingInABrokenTree(array $broken): void
    {
        $node = $this->node('node', $this->node('root'));
        static::model()->newQuery()->whereKey($node->getKey())->toBase()->update($broken);
        $node   = $this->fresh($node);
        $before = $this->shape()['node'];

        AnyWayWrittenCategory::$write = AnyWayWrittenCategory::OWN;
        AnyWayWrittenCategory::updating(static fn() => null);

        $node->fill(['title' => 'edited'])->save();

        static::assertSame($before, $this->shape()['edited']);
    }

    private function assertSound(string $case): void
    {
        $rows  = static::model()->newQuery()->get();
        $roots = $rows->whereNull('parent_id')->pluck('tree_id')->all();

        static::assertSame(array_values(array_unique($roots)), $roots, "Two roots in a tree: $case");

        try {
            $this->assertHealthy();
        } catch (AssertionFailedError) {
            static::fail("$case: " . json_encode($this->shape(), JSON_PRETTY_PRINT));
        }
    }
}
