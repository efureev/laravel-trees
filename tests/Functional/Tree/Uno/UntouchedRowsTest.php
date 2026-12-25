<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\Functional\Concerns\CountsStatements;
use Fureev\Trees\Tests\models\v5\Category;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * What a write leaves alone. A row rewritten with the values it had looks the same afterwards, and
 * is locked, logged and sent to the replicas all the same. PostgreSQL marks every version of a row
 * with the transaction it comes from, which is what gives it away.
 */
class UntouchedRowsTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;
    use CountsStatements;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, Category> root -> a, b (-> b1, b2, b3), c
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $b    = $this->node('b', $root);
        $b1   = $this->node('b1', $b);
        $b2   = $this->node('b2', $b);
        $b3   = $this->node('b3', $b);
        $c    = $this->node('c', $root);

        return array_map($this->fresh(...), compact('root', 'a', 'b', 'b1', 'b2', 'b3', 'c'));
    }

    /**
     * @return string The titles of the rows the operation has written, new ones included
     */
    private function rewritten(callable $operation): string
    {
        $versions = static fn() => DB::table('categories')->orderBy('id')->selectRaw('title, xmin::text as version')
            ->pluck('version', 'title')
            ->all();

        $before = $versions();
        $operation();

        return implode(' ', array_keys(array_diff_assoc($versions(), $before)));
    }

    #[Test]
    #[Group('K23')]
    public function anInsertWritesWhatComesAfterItAndWhatItIsIn(): void
    {
        $nodes = $this->tree();

        static::assertSame(
            'root d',
            $this->rewritten(static fn() => static::model(['title' => 'd'])->appendTo($nodes['root'])->save())
        );
        static::assertSame(
            'root b b3 c d b4',
            $this->rewritten(static fn() => static::model(['title' => 'b4'])->insertBefore($nodes['b3'])->save())
        );
    }

    #[Test]
    #[Group('K23')]
    public function aMoveWritesWhatLiesInBetween(): void
    {
        $nodes = $this->tree();

        static::assertSame(
            'b1 b2',
            $this->rewritten(static fn() => $nodes['b1']->insertAfter($nodes['b2'])->forceSave())
        );
        static::assertSame(
            'a b b1 b2 b3',
            $this->rewritten(static fn() => $nodes['a']->insertAfter($nodes['b'])->forceSave())
        );
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K23')]
    public function aSaveThatIsNotAboutTheTreeTakesOneStatement(): void
    {
        $nodes = $this->tree();

        static::assertSame(1, $this->statements(static fn() => $nodes['b']->fill(['title' => 'B'])->save()));
        static::assertSame(0, $this->statements(static fn() => $nodes['b']->save()));

        $nodes['a']->path = [1];
        static::assertSame('a', $this->rewritten(static fn() => $nodes['a']->save()));
    }

    /**
     * The rest of the table is of no interest to anybody, and there may be a great deal of it.
     */
    #[Test]
    #[Group('K23')]
    public function anEagerLoadReadsTheRelativesAlone(): void
    {
        $this->tree();
        $read = 0;
        Category::retrieved(
            static function () use (&$read) {
                $read++;
            }
        );

        $nodes = Category::query()->where('title', 'b')->with('descendants')->get();
        static::assertSame(['b1', 'b2', 'b3'], $nodes->first()->descendants->pluck('title')->all());
        static::assertSame((1 + 3), $read);

        $read  = 0;
        $nodes = Category::query()->where('title', 'b1')->with('ancestors')->get();
        static::assertSame(['root', 'b'], $nodes->first()->ancestors->pluck('title')->all());
        static::assertSame((1 + 2), $read);
    }
}
