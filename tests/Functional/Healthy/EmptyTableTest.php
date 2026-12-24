<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Healthy;

use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\Category;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The state of every application on the day it is installed. A table with no rows has no tree in
 * it, so there is nothing to be broken.
 */
class EmptyTableTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    #[Test]
    #[Group('F38')]
    #[Group('fixes')]
    public function anEmptyTableIsHealthy(): void
    {
        $checker = new HealthyChecker(static::modelClass());

        static::assertSame([], array_filter($checker->check()));
        static::assertFalse($checker->isBroken());
    }

    #[Test]
    public function thereIsNothingToRepairInIt(): void
    {
        static::assertSame(0, Category::fixTree());
    }
}
