<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Exceptions\DeleteRootException;
use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Exceptions\NotSupportedException;
use Fureev\Trees\Exceptions\UniqueRootException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Where a table with a single tree in it answers otherwise than one with many.
 */
trait OneTree
{
    #[Test]
    #[Group('C20')]
    #[Group('refused')]
    public function aSecondRootIsRefused(): void
    {
        $this->plant('root(a)');

        $this->assertRefused(UniqueRootException::class, fn() => $this->make('new')->makeRoot()->save());
        $this->assertRefused(UniqueRootException::class, fn() => $this->make('new')->saveAsRoot());
    }

    #[Test]
    #[Group('C21')]
    #[Group('refused')]
    public function aNewNodeWithoutAPlaceIsRefused(): void
    {
        $this->plant('root(a)');

        $this->assertRefused(NotSupportedException::class, fn() => $this->make('new')->save());
        $this->assertRefused(
            NotSupportedException::class,
            static fn() => static::modelClass()::create(['title' => 'new'])
        );
    }

    #[Test]
    #[Group('C22')]
    #[Group('refused')]
    public function thereIsNoTreeToChoose(): void
    {
        $this->plant('root(a)');

        $this->assertRefused(Exception::class, fn() => $this->make('new')->setTree(5));
    }

    #[Test]
    #[Group('M20')]
    #[Group('refused')]
    public function aNodeIsNotPromotedToARoot(): void
    {
        $this->plant('root(a(a1) b)');

        $this->assertRefused(Exception::class, fn() => $this->node('a')->makeRoot()->save());
        $this->assertRefused(Exception::class, fn() => $this->node('a')->saveAsRoot());
    }

    #[Test]
    #[Group('M21')]
    #[Group('refused')]
    public function aNodeCanNotLoseItsParent(): void
    {
        $this->plant('root(a(a1) b)');
        $node = $this->node('a');
        $node->setAttribute((string)$node->parentAttribute(), null);

        $this->assertRefused(Exception::class, static fn() => $node->save());
    }

    #[Test]
    #[Group('Q21')]
    public function theOnlyRootHasNoSiblings(): void
    {
        $this->plant('root(a)');

        static::assertSame([], $this->titles($this->node('root')->siblings()->get()));
        static::assertSame(['root'], $this->titles($this->node('root')->siblingsAndSelf()->get()));
    }

    #[Test]
    #[Group('D08')]
    #[Group('refused')]
    public function theLastNodeIsNotDeleted(): void
    {
        $this->plant('root');

        $this->assertRefused(DeleteRootException::class, fn() => $this->node('root')->delete());
    }
}
