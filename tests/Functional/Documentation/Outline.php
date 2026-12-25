<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A tree the way the documentation draws it, turned into rows and back.
 */
final class Outline
{
    public const string EMPTY = '(no rows)';

    private const string TRASHED = '/ \(trashed(?: (\d{4}-\d\d-\d\d))?\)$/';

    /**
     * @param class-string<Model> $model
     *
     * @return array<string, Model> the nodes as the database has them, by the names the examples use
     */
    public static function plant(string $model, string $drawing): array
    {
        $path    = [];
        $trashed = [];

        foreach ($drawing === self::EMPTY ? [] : explode("\n", $drawing) as $line) {
            preg_match('/^((?:[│ ]   )*(?:[├└]── )?)(.+)$/u', $line, $match);

            $depth = intdiv(mb_strlen($match[1]), 4);
            $title = (string)preg_replace(self::TRASHED, '', $match[2]);
            $node  = $model::query()->make(['title' => $title]);

            $depth === 0
                ? $node->makeRoot()->save()
                : $node->appendTo($path[($depth - 1)])->save();

            $path[$depth] = $node;

            if (preg_match(self::TRASHED, $match[2], $date) === 1) {
                $trashed[$title] = ($date[1] ?? '2026-01-01');
            }
        }

        foreach ($trashed as $title => $date) {
            $model::query()->where('title', $title)->toBase()->update(['deleted_at' => $date]);
        }

        return $model::query()->withoutGlobalScopes()->get()->keyBy(
            static fn(Model $node) => Str::camel($node->getAttribute('title'))
        )->all();
    }

    /**
     * Drawn by the parent links, in the order of the bounds: a health check tells whether they agree.
     *
     * @param class-string<Model> $model
     */
    public static function draw(string $model): string
    {
        $children = [];
        $rows     = $model::query()->withoutGlobalScopes()->reorder()->get()
            ->sortBy(static fn(Model $node) => [$node->getAttribute('tree_id'), $node->getAttribute('lft')]);

        foreach ($rows as $node) {
            $children[($node->getAttribute('parent_id') ?? '')][] = $node;
        }

        $lines = self::lines($children, '', '');

        return $lines === [] ? self::EMPTY : implode("\n", $lines);
    }

    /**
     * @param array<array-key, list<Model>> $children by the key of the parent
     *
     * @return list<string>
     */
    private static function lines(array $children, int|string $parent, string $indent): array
    {
        $lines = [];
        $row   = ($children[$parent] ?? []);

        foreach ($row as $index => $node) {
            $isLast = $index === array_key_last($row);
            $date   = $node->getAttribute('deleted_at');
            $label  = $node->getAttribute('title') .
                ($date === null ? '' : ' (trashed ' . substr((string)$date, 0, 10) . ')');

            $branch = match (true) {
                $parent === '' => '',
                $isLast        => '└── ',
                default        => '├── ',
            };
            $below = match (true) {
                $parent === '' => '',
                $isLast        => '    ',
                default        => '│   ',
            };

            $lines[] = $indent . $branch . $label;

            array_push($lines, ...self::lines($children, $node->getKey(), $indent . $below));
        }

        return $lines;
    }

    /**
     * The date of the trash is compared where the page gives one.
     */
    public static function withoutDates(string $drawing): string
    {
        return (string)preg_replace('/ \(trashed \d{4}-\d\d-\d\d\)$/m', ' (trashed)', $drawing);
    }
}
