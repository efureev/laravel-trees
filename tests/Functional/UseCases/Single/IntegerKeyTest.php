<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Single;

use Fureev\Trees\Tests\Functional\UseCases\Cases\Collecting;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Creating;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Deleting;
use Fureev\Trees\Tests\Functional\UseCases\Cases\HardDeletes;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Listening;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Moving;
use Fureev\Trees\Tests\Functional\UseCases\Cases\OneTree;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Reading;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Repairing;
use Fureev\Trees\Tests\Functional\UseCases\UseCaseTestCase;
use Fureev\Trees\Tests\models\v5\Category;
use PHPUnit\Framework\Attributes\Group;

/**
 * An integer key, the columns as they come.
 */
#[Group('use-cases')]
final class IntegerKeyTest extends UseCaseTestCase
{
    use Creating;
    use Moving;
    use Deleting;
    use HardDeletes;
    use Listening;
    use Reading;
    use Collecting;
    use Repairing;
    use OneTree;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }
}
