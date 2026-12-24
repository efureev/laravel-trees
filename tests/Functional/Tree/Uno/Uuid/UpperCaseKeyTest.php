<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno\Uuid;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\CategoryWithUuid;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;

/**
 * PostgreSQL returns a UUID in lower case, however it was written.
 */
class UpperCaseKeyTest extends AbstractFunctionalTreeTestCase
{
    /**
     * @return class-string<CategoryWithUuid>
     */
    protected static function modelClass(): string
    {
        return CategoryWithUuid::class;
    }

    #[Test]
    public function aNodeWrittenInUpperCaseIsMovedAndDeleted(): void
    {
        $nodes = [];

        foreach (['root', 'a', 'b'] as $title) {
            $nodes[$title]     = static::model(['title' => $title]);
            $nodes[$title]->id = strtoupper((string)Str::uuid());

            $title === 'root'
                ? $nodes[$title]->makeRoot()->save()
                : $nodes[$title]->appendTo($nodes['root'])->save();
        }

        $nodes['b']->appendTo($nodes['a'])->save();
        static::assertSame(['root', 'a'], $this->parentsOf('b'));

        $nodes['a']->delete();
        static::assertSame(['root'], $this->parentsOf('b'));
    }

    /**
     * @return list<string>
     */
    private function parentsOf(string $title): array
    {
        return CategoryWithUuid::query()->where('title', $title)->firstOrFail()->parents()->pluck('title')->all();
    }
}
