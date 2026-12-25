<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * What the comments of an example are turned into.
 */
final class Check
{
    public function __construct(private readonly string $table)
    {
    }

    public function gives(mixed $expected, mixed $actual, string $code): void
    {
        Assert::assertSame($expected, $this->plain($actual), $code);
    }

    /**
     * @param class-string<Throwable> $exception
     */
    public function refuses(string $exception, Closure $call, string $code): void
    {
        $before = $this->rows();

        try {
            $call();
        } catch (Throwable $e) {
            Assert::assertSame($exception, $e::class, "$code\n{$e->getMessage()}");
            Assert::assertSame($before, $this->rows(), "$code\nThe refusal has changed the table.");

            return;
        }

        Assert::fail("$code\nNothing was thrown.");
    }

    /**
     * Nodes are named on a page by their titles.
     */
    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Model => $value->getAttribute('title'),
            is_iterable($value)     => array_map($this->plain(...), collect($value)->all()),
            default                 => $value,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return DB::table($this->table)->orderBy('id')->get()->map(static fn(object $row) => (array)$row)->all();
    }
}
