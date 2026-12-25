<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Exceptions\UniqueRootException;
use Fureev\Trees\Exceptions\UnsavedNodeException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

trait Creating
{
    #[Test]
    #[Group('C01')]
    public function theFirstRootIsCreated(): void
    {
        $this->plant();

        static::assertTrue($this->make('root')->makeRoot()->save());

        $this->assertForest('root');
    }

    #[Test]
    #[Group('C02')]
    public function theFirstRootIsCreatedInOneCall(): void
    {
        $this->plant();

        static::assertTrue($this->make('root')->saveAsRoot());

        $this->assertForest('root');
    }

    #[Test]
    #[Group('C03')]
    public function aNodeIsAppendedAsTheLastChild(): void
    {
        $this->plant('root(a(a1) b)');

        $node = $this->make('new');
        $node->appendTo($this->node('a'))->save();

        $this->assertForest('root(a(a1 new) b)');
        static::assertTrue($node->isEqualTo($this->node('new')), 'The object knows where its row is.');
    }

    #[Test]
    #[Group('C04')]
    public function aNodeIsPrependedAsTheFirstChild(): void
    {
        $this->plant('root(a(a1) b)');

        $this->make('new')->prependTo($this->node('a'))->save();

        $this->assertForest('root(a(new a1) b)');
    }

    #[Test]
    #[Group('C05')]
    public function aNodeIsInsertedBeforeASibling(): void
    {
        $this->plant('root(a b(b1))');

        $this->make('new')->insertBefore($this->node('b'))->save();

        $this->assertForest('root(a new b(b1))');
    }

    #[Test]
    #[Group('C06')]
    public function aNodeIsInsertedAfterASibling(): void
    {
        $this->plant('root(a(a1) b)');

        $this->make('new')->insertAfter($this->node('a'))->save();

        $this->assertForest('root(a(a1) new b)');
    }

    #[Test]
    #[Group('C07')]
    public function aNodeIsCreatedByItsParentColumn(): void
    {
        $this->plant('root(a(a1) b)');

        $node = $this->make('new');
        $node->setAttribute((string)$node->parentAttribute(), $this->node('a')->getKey());
        $node->save();

        $this->assertForest('root(a(a1 new) b)');
    }

    #[Test]
    #[Group('C08')]
    public function aNodeIsCreatedThroughTheChildrenRelation(): void
    {
        $this->plant('root(a(a1) b)');

        $this->node('a')->children()->create(['title' => 'new']);
        $this->node('b')->children()->save($this->make('newer'));

        $this->assertForest('root(a(a1 new) b(newer))');
    }

    #[Test]
    #[Group('C09')]
    public function nodesAreAddedThroughAParentLoadedOnce(): void
    {
        $this->plant('root(a b)');
        $a = $this->node('a');
        $b = $this->node('b');

        foreach (['1', '2', '3'] as $number) {
            $this->make("a$number")->appendTo($a)->save();
            $this->make("b$number")->prependTo($b)->save();
        }

        $this->assertForest('root(a(a1 a2 a3) b(b3 b2 b1))');
    }

    #[Test]
    #[Group('C10')]
    public function aChainGrowsAsDeepAsItIsAsked(): void
    {
        $this->plant('root');
        $parent = $this->node('root');

        for ($level = 1; $level <= 12; $level++) {
            $node = $this->make("n$level");
            $node->appendTo($parent)->save();
            static::assertSame($level, $node->levelValue());
            $parent = $node;
        }

        $this->assertForest('root(n1(n2(n3(n4(n5(n6(n7(n8(n9(n10(n11(n12))))))))))))');
    }

    #[Test]
    #[Group('C11')]
    #[Group('F75')]
    #[Group('fixes')]
    #[Group('refused')]
    public function aTargetThatIsNotSavedIsRefused(): void
    {
        $this->plant('root(a)');

        foreach (self::PLACES as $place) {
            $this->assertRefused(
                UnsavedNodeException::class,
                fn() => $this->make('new')->$place($this->make('unsaved'))->save(),
                $place
            );
        }
    }

    #[Test]
    #[Group('C12')]
    #[Group('refused')]
    public function aParentThatDoesNotExistIsRefused(): void
    {
        $this->plant('root(a)');

        $node = $this->make('new');
        $node->setAttribute((string)$node->parentAttribute(), $this->absentKey());

        $this->assertRefused(NotSupportedException::class, static fn() => $node->save());
    }

    #[Test]
    #[Group('C13')]
    #[Group('refused')]
    public function aNewNodeBesideTheRootIsRefused(): void
    {
        $this->plant('root(a)');

        foreach (['insertBefore', 'insertAfter'] as $place) {
            $this->assertRefused(
                UniqueRootException::class,
                fn() => $this->make('new')->$place($this->node('root'))->save(),
                $place
            );
        }
    }

    #[Test]
    #[Group('C14')]
    public function manyNodesAreCreatedThroughTheChildrenRelation(): void
    {
        $this->plant('root(a(a1) b)');

        $this->node('a')->children()->createMany([['title' => 'n1'], ['title' => 'n2'], ['title' => 'n3']]);

        $this->assertForest('root(a(a1 n1 n2 n3) b)');
    }

    #[Test]
    #[Group('C15')]
    public function aNodeIsFoundOrCreatedUnderItsParent(): void
    {
        $this->plant('root(a(a1) b)');
        $values = [(string)static::model()->parentAttribute() => $this->node('b')->getKey()];

        static::modelClass()::unguarded(
            static function () use ($values) {
                static::modelClass()::firstOrCreate(['title' => 'new'], $values);
                static::modelClass()::firstOrCreate(['title' => 'a1'], $values);
            }
        );

        $this->assertForest('root(a(a1) b(new))');
    }

    #[Test]
    #[Group('C16')]
    public function aCopyOfANodeGoesWhereItIsPut(): void
    {
        $this->plant('root(a(a1) b)');
        $source = $this->node('a');

        $source->replicate()->fill(['title' => 'twin'])->save();
        $source->replicate()->fill(['title' => 'copy'])->prependTo($this->node('b'))->save();

        $this->assertForest('root(a(a1) b(copy) twin)');
    }
}
