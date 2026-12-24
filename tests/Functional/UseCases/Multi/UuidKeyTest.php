<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Multi;

use Fureev\Trees\Tests\Functional\UseCases\Cases\Collecting;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Creating;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Deleting;
use Fureev\Trees\Tests\Functional\UseCases\Cases\HardDeletes;
use Fureev\Trees\Tests\Functional\UseCases\Cases\ManyTrees;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Listening;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Moving;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Reading;
use Fureev\Trees\Tests\Functional\UseCases\Cases\Repairing;
use Fureev\Trees\Tests\Functional\UseCases\UseCaseTestCase;
use Fureev\Trees\Tests\models\v5\MultiCategoryWithUuid;
use PHPUnit\Framework\Attributes\Group;

/**
 * A UUID key, a UUID tree id.
 */
#[Group('use-cases')]
final class UuidKeyTest extends UseCaseTestCase
{
    use Creating;
    use Moving;
    use Deleting;
    use HardDeletes;
    use Listening;
    use Reading;
    use Collecting;
    use Repairing;
    use ManyTrees;

    /**
     * @return class-string<MultiCategoryWithUuid>
     */
    protected static function modelClass(): string
    {
        return MultiCategoryWithUuid::class;
    }
}
