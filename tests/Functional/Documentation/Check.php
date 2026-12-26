<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * What the comments of an example are turned into.
 */
final class Check
{
    /**
     * @param bool $isStamped the page says that what is refused leaves a new `updated_at` behind
     */
    public function __construct(private readonly string $table, private readonly bool $isStamped = false)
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

        // Within the same second a new `updated_at` looks like the old one.
        Date::setTestNow(Date::now()->addMinute());

        try {
            $call();
        } catch (Throwable $e) {
            Assert::assertSame($exception, $e::class, "$code\n{$e->getMessage()}");
            $this->assertUntouched($before, $code);

            return;
        }

        Assert::fail("$code\nNothing was thrown.");
    }

    /**
     * @param array<int, array<string, mixed>> $before
     */
    private function assertUntouched(array $before, string $code): void
    {
        $after = $this->rows();

        if ($this->isStamped) {
            Assert::assertNotSame($before, $after, "$code\nNo node has a new `updated_at`, and the page says so.");

            $unstamped = static fn(array $row) => array_diff_key($row, ['updated_at' => null]);
            $before    = array_map($unstamped, $before);
            $after     = array_map($unstamped, $after);
        }

        Assert::assertSame($before, $after, "$code\nThe refusal has changed the table.");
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
