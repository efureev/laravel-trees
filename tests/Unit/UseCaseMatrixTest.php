<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Unit;

use FilesystemIterator;
use Fureev\Trees\Collection;
use Fureev\Trees\QueryBuilderV2;
use Fureev\Trees\Table;
use Fureev\Trees\UseTree;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

/**
 * docs/UseCaseMatrix.md says what the package does in every use case and which test proves it. A
 * table like that is right on the day it is written; this keeps it right.
 *
 * A test names its row with `#[Group('C07')]`. A row of the matrix has a cell for each kind of
 * model, and the shapes in `tests/Functional/UseCases` have to agree with it, all of them.
 */
class UseCaseMatrixTest extends AbstractUnitTestCase
{
    private const string TESTS = __DIR__ . '/..';

    private const string DOCS = __DIR__ . '/../../docs';

    private const string NONE = '–';

    /**
     * @return array<string, list<string>> the cells after the first, by the first
     */
    private function rows(string $prefix): array
    {
        preg_match_all(
            "/^\| ({$prefix}\d\d) \|(.+)\|$/m",
            (string)file_get_contents(self::DOCS . '/UseCaseMatrix.md'),
            $matches
        );

        static::assertSame(array_unique($matches[1]), $matches[1], 'A row is there twice.');

        return array_map(
            static fn(string $cells) => array_map(trim(...), explode(' | ', $cells)),
            array_combine($matches[1], $matches[2])
        );
    }

    /**
     * @return iterable<string, ReflectionClass<object>> by the path below `tests/`
     */
    private function testClasses(): iterable
    {
        $root  = (string)realpath(self::TESTS);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if (!str_ends_with((string)$file, 'Test.php')) {
                continue;
            }

            $path = substr((string)$file, (strlen($root) + 1), -4);

            yield $path => new ReflectionClass('Fureev\\Trees\\Tests\\' . strtr($path, '/', '\\'));
        }
    }

    /**
     * @return list<string>
     */
    private function groupsOf(ReflectionMethod $method): array
    {
        return array_map(
            static fn(ReflectionAttribute $attribute) => (string)$attribute->getArguments()[0],
            $method->getAttributes(Group::class)
        );
    }

    /**
     * What the four cells of a row have to say, going by the tests.
     *
     * @return array<string, list<string>>
     */
    private function outcomes(): array
    {
        $kinds  = [];
        $shapes = [];

        foreach ($this->testClasses() as $path => $class) {
            if (preg_match('~^Functional/UseCases/(Single|Multi)/(\w+)Test$~', $path, $match) !== 1) {
                continue;
            }

            $kind = ((($match[1] === 'Multi') ? 2 : 0) + (($match[2] === 'SoftDelete') ? 1 : 0));

            $shapes[$kind][] = $path;

            foreach ($class->getMethods() as $method) {
                $groups = $this->groupsOf($method);

                foreach (preg_grep('/^[A-EG-Z]\d\d$/', $groups) ?: [] as $id) {
                    $kinds[$id][$kind][$path] = match (true) {
                        in_array('refused', $groups, true) => '✗',
                        str_starts_with($id, 'L') => '⚠',
                        default => '✓',
                    };
                }
            }
        }

        $outcomes = [];

        foreach ($kinds as $id => $byKind) {
            foreach ($shapes as $kind => $paths) {
                $cells = ($byKind[$kind] ?? []);

                static::assertContains(count($cells), [0, count($paths)], "$id is missing from some of the shapes.");
                static::assertLessThanOrEqual(1, count(array_unique($cells)), "$id goes one way here, another there.");

                $outcomes[$id][$kind] = (array_first($cells) ?? self::NONE);
            }

            ksort($outcomes[$id]);
        }

        ksort($outcomes);

        return $outcomes;
    }

    #[Test]
    public function theMatrixSaysWhatTheTestsProve(): void
    {
        $written = array_map(
            static fn(array $cells) => array_slice($cells, -4),
            $this->rows('[CMDRQTHSEL]')
        );
        ksort($written);

        static::assertSame($this->outcomes(), $written);
    }

    /**
     * The tables of the fixes and of the special models name their tests one by one.
     */
    #[Test]
    public function theTestsNamedAreTheOnesMarked(): void
    {
        $marked = [];

        foreach ($this->testClasses() as $class) {
            foreach ($class->getMethods() as $method) {
                $groups = $this->groupsOf($method);

                foreach (preg_grep('/^[FK]\d\d$/', $groups) ?: [] as $id) {
                    $case = array_first(preg_grep('/^[CMDRQTHSEL]\d\d$/', $groups) ?: []);

                    $marked[$id][] = ($case ?? "{$class->getShortName()}::{$method->getName()}");
                }
            }
        }

        $written = array_map(
            static function (array $cells) {
                preg_match_all('/`(\w+::\w+)`|\b([CMDRQTHSEL]\d\d)\b/', array_last($cells), $matches);

                return array_values(array_filter(array_merge($matches[1], $matches[2])));
            },
            $this->rows('[FK]')
        );

        $sorted = static function (array $rows): array {
            ksort($rows);

            return array_map(
                static function (array $tests) {
                    $tests = array_unique($tests);
                    sort($tests);

                    return $tests;
                },
                $rows
            );
        };

        static::assertNotSame([], $written);
        static::assertSame($sorted($marked), $sorted($written));
    }

    /**
     * The matrix tells how to see the tests of the fixes fail on the release before, by their group.
     * One without it would be left out, and nobody would know.
     */
    #[Test]
    public function theTestsOfTheFixesRunTogether(): void
    {
        $astray = [];

        foreach ($this->testClasses() as $class) {
            foreach ($class->getMethods() as $method) {
                $groups = $this->groupsOf($method);

                if (in_array('fixes', $groups, true) !== (preg_grep('/^F\d\d$/', $groups) !== [])) {
                    $astray[] = "{$class->getShortName()}::{$method->getName()}";
                }
            }
        }

        static::assertSame([], $astray);
    }

    /**
     * A method nobody has a case for is a hole in the matrix. The ones the reference lists as
     * internal are not for applications to call.
     */
    #[Test]
    public function everyPublicMethodIsPartOfACase(): void
    {
        $reference = (string)file_get_contents(self::DOCS . '/ApiReference.md');
        $internal  = (string)strstr($reference, '## Internal');
        $cases     = implode(
            "\n",
            array_map(file_get_contents(...), glob(self::TESTS . '/Functional/UseCases/Cases/*.php') ?: [])
        );
        $missing   = [];

        foreach ([UseTree::class, QueryBuilderV2::class, Collection::class, Table::class] as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();

                if ($method->class !== $class || str_starts_with($name, '__') || str_contains($internal, "`$name()`")) {
                    continue;
                }

                if (preg_match('/\b' . preg_quote($name, '/') . '\b/', $cases) !== 1) {
                    $missing[] = "$method->class::$name";
                }
            }
        }

        static::assertSame([], $missing);
    }
}
