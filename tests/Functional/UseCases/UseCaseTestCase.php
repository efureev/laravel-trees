<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases;

use Closure;
use Fureev\Trees\Collection;
use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use Illuminate\Support\Str;
use Throwable;

/**
 * The use cases of docs/UseCaseMatrix.md, one test each, run against every shape a model can
 * have. A shape is a class in `Single/` or `Multi/`; the cases are the traits in `Cases/`.
 *
 * A case states the tree before and the tree after. What stands between the two is checked every
 * time: each row is numbered from scratch and compared, and on a multi-tree model a second tree
 * grows next to the one at work and has to come out untouched.
 */
abstract class UseCaseTestCase extends AbstractFunctionalTreeTestCase
{
    protected const array PLACES = [
        'appendTo',
        'prependTo',
        'insertBefore',
        'insertAfter',
    ];

    private const string NEIGHBOUR = 'other(x(x1) y)';

    /** @var list<array<string, mixed>> */
    private array $neighbour = [];

    /**
     * Grows the trees described, node by node, the way an application does.
     */
    protected function plant(string $outline = ''): Forest
    {
        if (static::model()->isMulti()) {
            $this->grow(self::NEIGHBOUR);
            $this->neighbour = $this->rowsOf(Forest::parse(self::NEIGHBOUR)->titles());
        }

        $this->grow($outline);
        $this->assertForest($outline);

        return Forest::parse($outline);
    }

    private function grow(string $outline): void
    {
        $forest = Forest::parse($outline);

        foreach ($outline === '' ? [] : $forest->titles() as $title) {
            $node = $this->make($title);

            $forest->isRoot($title)
                ? $node->makeRoot()->save()
                : $node->appendTo($this->node($forest->parentOf($title)))->save();
        }
    }

    protected function make(string $title): AbstractModel
    {
        return static::model(['title' => $title]);
    }

    /**
     * The node as its row is now, trashed or not.
     */
    protected function node(string $title): AbstractModel
    {
        return static::model()->newQueryWithoutScopes()->where('title', $title)->firstOrFail();
    }

    /**
     * @param iterable<AbstractModel>|null $nodes
     *
     * @return list<string>
     */
    protected function titles(?iterable $nodes): array
    {
        return Collection::make($nodes)->pluck('title')->values()->all();
    }

    /**
     * Compares the whole table with the outlines, a trashed node being written as `~a`.
     *
     * The neighbour tree is left out of it unless the case names it: it must be as it was planted.
     */
    protected function assertForest(string|Forest $expected, string $message = ''): void
    {
        $expected = is_string($expected) ? Forest::parse($expected) : $expected;
        $trees    = $this->outlines($message);

        if ($this->neighbour !== [] && !in_array('other', $expected->titles() ?: [], true)) {
            static::assertSame(
                $this->neighbour,
                $this->rowsOf(Forest::parse(self::NEIGHBOUR)->titles()),
                trim("$message The tree next to it has changed.")
            );
            $trees = array_values(array_diff($trees, [self::NEIGHBOUR]));
        }

        static::assertSame($expected->trees(), $trees, $message);
    }

    /**
     * Draws the trees by the parent links and numbers them anew. A row numbered differently in
     * the table, or reached from no root, fails the case.
     *
     * @return list<string>
     */
    private function outlines(string $message): array
    {
        $model   = static::model();
        $columns = $model->getTreeConfig()->columnsNames();
        $trees   = [];

        foreach ($this->rows() as $row) {
            [
                $left,
                $right,
                $level,
                $parent,
            ] = array_map(static fn(string $name) => $row[$name], $columns);

            $tree = $model->isMulti() ? $row[$columns[4]] : '';

            $trees[$tree][($parent ?? '')][$left . '|' . $row['title']] = [
                'key'    => $row[$model->getKeyName()],
                'title'  => $row['title'],
                'name'   => (($row['deleted_at'] ?? null) === null ? '' : '~') . $row['title'],
                'bounds' => [
                    $left,
                    $right,
                    $level,
                ],
            ];
        }

        $outlines = [];

        foreach ($trees as $children) {
            static::assertCount(1, ($children[''] ?? []), trim("$message A tree has one root."));

            $counter = 0;
            $reached = 0;
            $wrong   = [];

            $draw = static function (
                array $node,
                int $level
            ) use (
                &$draw,
                &$counter,
                &$reached,
                &$wrong,
                $children
            ): string {
                $reached++;
                $left  = ++$counter;
                $below = ($children[$node['key']] ?? []);
                ksort($below, SORT_NATURAL);
                $drawn  = array_map(static fn(array $child) => $draw($child, ($level + 1)), $below);
                $bounds = [
                    $left,
                    ++$counter,
                    $level,
                ];

                if ($bounds !== $node['bounds']) {
                    $wrong[$node['title']] = implode('-', $node['bounds']) . ', not ' . implode('-', $bounds);
                }

                return $node['name'] . ($drawn === [] ? '' : '(' . implode(' ', $drawn) . ')');
            };

            $outlines[] = $outline = $draw(array_first($children['']), 0);

            static::assertSame([], $wrong, trim("$message Numbered wrong in $outline."));
            static::assertSame(
                array_sum(array_map(count(...), $children)),
                $reached,
                trim("$message Rows out of reach.")
            );
        }

        sort($outlines);

        return $outlines;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function rows(): array
    {
        return static::model()
            ->newQueryWithoutScopes()
            ->toBase()
            ->orderBy(static::model()->getKeyName())
            ->get()
            ->map(static fn(object $row) => (array)$row)
            ->all();
    }

    /**
     * @param list<string> $titles
     *
     * @return list<array<string, mixed>>
     */
    private function rowsOf(array $titles): array
    {
        return array_values(
            array_filter($this->rows(), static fn(array $row) => in_array($row['title'], $titles, true))
        );
    }

    /**
     * The call raises exactly this exception, and not a row of the table is different after it.
     *
     * @param class-string<Throwable> $exception
     */
    protected function assertRefused(string $exception, Closure $call, string $message = ''): void
    {
        $before = $this->rows();
        $raised = null;

        try {
            $call();
        } catch (Throwable $raised) {
        }

        static::assertSame(
            $exception,
            ($raised === null ? null : $raised::class),
            trim("$message {$raised?->getMessage()}")
        );
        static::assertSame($before, $this->rows(), trim("$message The refused call has written something."));
    }

    protected function assertHealthy(): void
    {
        static::assertSame([], array_filter((new HealthyChecker(static::modelClass()))->check()));
    }

    /**
     * Runs the call and takes back whatever it wrote, so that a case can try hundreds of them.
     */
    protected function onceOnly(Closure $call): void
    {
        $connection = static::model()->getConnection();
        $connection->beginTransaction();

        try {
            $call();
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * A key of the right type that belongs to no row.
     */
    protected function absentKey(): int|string
    {
        $model = static::model();

        return $model->getIncrementing() ? 999_999 : $model->newUniqueId();
    }

    /**
     * A tree id of the right type that no tree has.
     */
    protected function freeTreeId(): int|string
    {
        $type = static::model()->treeAttribute()?->type();

        return match (true) {
            $type?->isInteger() => 4200,
            default => $type?->name === 'ULID' ? strtolower((string)Str::ulid()) : (string)Str::uuid(),
        };
    }
}
