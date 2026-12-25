<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Closure;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\LockingCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * `setKeysForSaveQuery()` is where a model says which row it is to write to. A condition added there is
 * still a condition: the row that does not meet it stays, and so does its place in the tree.
 */
class OptimisticLockTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<LockingCategory>
     */
    protected static function modelClass(): string
    {
        return LockingCategory::class;
    }

    /**
     * @return array<string, array{Closure(LockingCategory, LockingCategory): mixed, array<string, string>, bool}>
     */
    public static function writeProvider(): array
    {
        $writes = [
            'a move'                  => [
                static fn(LockingCategory $node, LockingCategory $target) => $node->appendTo($target)->save(),
                [
                    'root' => '1-8 L0 -',
                    'a'    => '3-6 L2 b',
                    'a1'   => '4-5 L3 a',
                    'b'    => '2-7 L1 root',
                ],
            ],
            'a move by the column'    => [
                static fn(LockingCategory $node, LockingCategory $target) => $node
                    ->setAttribute('parent_id', $target->getKey())
                    ->save(),
                [
                    'root' => '1-8 L0 -',
                    'a'    => '3-6 L2 b',
                    'a1'   => '4-5 L3 a',
                    'b'    => '2-7 L1 root',
                ],
            ],
            'a move between siblings' => [
                static fn(LockingCategory $node, LockingCategory $target) => $node->insertAfter($target)->forceSave(),
                [
                    'root' => '1-8 L0 -',
                    'a'    => '4-7 L1 root',
                    'a1'   => '5-6 L2 a',
                    'b'    => '2-3 L1 root',
                ],
            ],
        ];

        $cases = [];

        foreach ($writes as $name => $write) {
            foreach ([false, true] as $isHeard) {
                $write['isHeard'] = $isHeard;

                $cases[$name . ($isHeard ? ', with listeners on' : '')] = array_values($write);
            }
        }

        return $cases;
    }

    /**
     * @param Closure(LockingCategory, LockingCategory): mixed $write
     * @param array<string, string> $after
     */
    #[Test]
    #[DataProvider('writeProvider')]
    #[Group('K13')]
    #[Group('F59')]
    #[Group('fixes')]
    public function aRowThatSomebodyElseHasChangedKeepsItsPlace(Closure $write, array $after, bool $isHeard): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $b = $this->node('b', $root);

        foreach ($isHeard ? ['saving', 'updating'] : [] as $event) {
            LockingCategory::$event(static fn() => null);
        }

        $before = $this->shape();
        $mine   = $this->fresh($a);

        static::model()->newQuery()->toBase()->where('title', 'a')->update(['title' => 'theirs']);
        $write($mine, $b);
        static::model()->newQuery()->toBase()->where('title', 'theirs')->update(['title' => 'a']);

        static::assertSame($before, $this->shape());
        $this->assertHealthy();

        // Read again, it has what the row has.
        $write($this->fresh($a), $b);

        static::assertSame($after, $this->shape());
        $this->assertHealthy();
    }

    /**
     * A delete reads the node again before anything else, and so the row holds what the model knows.
     */
    #[Test]
    #[Group('K13')]
    public function aDeleteGoesByTheRowAsItIsNow(): void
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $this->node('a1', $a);
        $mine = $this->fresh($a);

        static::model()->newQuery()->toBase()->where('title', 'a')->update(['title' => 'theirs']);

        static::assertTrue($mine->delete());
        static::assertSame(
            [
                'root' => '1-4 L0 -',
                'a1'   => '2-3 L1 root',
            ],
            $this->shape()
        );
        $this->assertHealthy();
    }
}
