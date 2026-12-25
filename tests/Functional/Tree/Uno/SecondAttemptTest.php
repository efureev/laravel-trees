<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * `DB::transaction($callback, 3)` runs the callback again when the database asks for it. The rows
 * are back by then, and the models are the ones the first attempt has been working with.
 */
class SecondAttemptTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, Category> root -> a (-> a1), b (-> b1), c
     */
    private function tree(): array
    {
        $root = $this->node('root');
        $a    = $this->node('a', $root);
        $a1   = $this->node('a1', $a);
        $b    = $this->node('b', $root);
        $b1   = $this->node('b1', $b);
        $c    = $this->node('c', $root);

        return array_map($this->fresh(...), compact('root', 'a', 'a1', 'b', 'b1', 'c'));
    }

    /**
     * The first statement that meets the condition fails the way it does under two writers.
     */
    private function failOnce(string $condition, string $event = 'update'): void
    {
        DB::unprepared(
            <<<SQL
            drop sequence if exists attempts;
            create sequence attempts;
            create or replace function fail_once() returns trigger language plpgsql as \$\$
            begin
                if $condition and nextval('attempts') = 1 then
                    raise exception 'could not serialize access due to concurrent update' using errcode = '40001';
                end if;
                return new;
            end \$\$;
            create trigger fail_once before $event on categories for each row execute function fail_once();
            SQL
        );
    }

    /**
     * With somebody listening the rows are read back amid the write, which the first attempt has
     * told the model about.
     */
    #[Test]
    #[Group('K28')]
    #[TestWith([false, false])]
    #[TestWith([false, true])]
    #[TestWith([true, false])]
    #[TestWith([true, true])]
    public function aMoveIsMade(bool $isHeard, bool $isByColumn): void
    {
        [
            'a' => $a,
            'b' => $b,
        ] = $this->tree();
        $this->failOnce('new.lvl < 0');

        if ($isHeard) {
            Category::updating(static fn() => null);
        }

        if ($isByColumn) {
            $b->parent_id = $a->getKey();
        }

        DB::transaction(static fn() => $isByColumn ? $b->save() : $b->appendTo($a)->save(), 3);

        static::assertSame('5-8 L2 a', $this->shape()['b']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K28')]
    #[TestWith(['new.lft < old.lft'])]
    #[TestWith(["new.title = 'touched'"])]
    public function aBranchIsDeleted(string $failure): void
    {
        [
            'a' => $a,
            'c' => $c,
        ] = $this->tree();
        $this->failOnce($failure);

        DB::transaction(
            static function () use ($a, $c) {
                $a->deleteWithChildren();
                $c->update(['title' => 'touched']);
            },
            3
        );

        static::assertSame(
            [
                'root'    => '1-8 L0 -',
                'b'       => '2-5 L1 root',
                'b1'      => '3-4 L2 b',
                'touched' => '6-7 L1 root',
            ],
            $this->shape()
        );
        static::assertFalse($a->exists);
    }

    #[Test]
    #[Group('K28')]
    #[Group('F69')]
    #[Group('fixes')]
    public function aNodeIsDeletedAndItsChildrenStay(): void
    {
        ['a' => $a] = $this->tree();
        $this->failOnce('new.lft < old.lft');

        DB::transaction(static fn() => $a->delete(), 3);

        static::assertSame('2-3 L1 root', $this->shape()['a1']);
        static::assertCount(5, $this->shape());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K28')]
    public function aNodeIsInserted(): void
    {
        ['a' => $a] = $this->tree();
        $this->failOnce('true', 'insert');
        Category::creating(static fn() => null);
        $new = static::model(['title' => 'new']);

        DB::transaction(static fn() => $new->prependTo($a)->save(), 3);

        static::assertSame('3-4 L2 a', $this->shape()['new']);
        $this->assertHealthy();
    }
}
