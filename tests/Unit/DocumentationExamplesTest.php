<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every PHP example in the documentation has to parse. A doc example that does not compile is
 * worse than no example: it is followed, and it fails.
 *
 * Complete files are linted as they are; a fragment that starts with a visibility keyword is
 * wrapped in a class first, since that is where it belongs.
 */
class DocumentationExamplesTest extends AbstractUnitTestCase
{
    private const ROOT = __DIR__ . '/../..';

    /**
     * @return list<string>
     */
    private static function pages(): array
    {
        return array_merge(
            glob(self::ROOT . '/docs/*.md') ?: [],
            glob(self::ROOT . '/docs/*/*.md') ?: [],
            [
                self::ROOT . '/CONTRIBUTING.md',
                self::ROOT . '/Readme.md',
            ]
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function exampleProvider(): array
    {
        $examples = [];

        foreach (self::pages() as $file) {
            preg_match_all('/```php\n(.*?)```/s', (string)file_get_contents($file), $matches);

            foreach ($matches[1] as $index => $code) {
                $examples[basename($file) . ' #' . ($index + 1)] = [
                    basename($file),
                    $code,
                ];
            }
        }

        return $examples;
    }

    #[Test]
    #[DataProvider('exampleProvider')]
    public function everyDocumentationExampleParses(string $file, string $code): void
    {
        $trimmed = ltrim($code);

        if (str_starts_with($trimmed, '<?php')) {
            $source = $code;
        } elseif (preg_match('/^(public|protected|private|abstract|final)\s/', $trimmed) === 1) {
            $source = "<?php\nclass DocFragment\n{\n$code\n}\n";
        } else {
            $source = "<?php\n$code";
        }

        $path = tempnam(sys_get_temp_dir(), 'doc') . '.php';
        file_put_contents($path, $source);

        $output = [];
        $status = 0;
        exec('php -l ' . escapeshellarg($path) . ' 2>&1', $output, $status);

        @unlink($path);

        static::assertSame(0, $status, "$file does not parse:\n" . implode("\n", $output));
    }

    #[Test]
    public function everyDocumentationPageIsLinkedFromTheReadme(): void
    {
        $readme = (string)file_get_contents(self::ROOT . '/Readme.md');

        foreach (glob(self::ROOT . '/docs/*.md') ?: [] as $page) {
            static::assertStringContainsString(
                basename($page),
                $readme,
                basename($page) . ' is not listed in the readme, so nothing links to it'
            );
        }
    }

    /**
     * A heading that is worded differently takes its anchor along, and nobody notices.
     */
    #[Test]
    public function everyLinkBetweenThePagesLeadsSomewhere(): void
    {
        $broken = [];

        // The guide shows what a line was and what it is now, which is nothing to be parsed.
        foreach ([...self::pages(), self::ROOT . '/MigrationGuide.md'] as $page) {
            preg_match_all('/\]\((?!https?:)([^)#\s]*)(?:#([^)\s]+))?\)/', self::prose($page), $links, PREG_SET_ORDER);

            foreach ($links as $link) {
                $target = $link[1] === '' ? $page : dirname($page) . "/$link[1]";

                // Pictures and the license stay out of the image the tests are run in.
                if (!str_ends_with($target, '.md')) {
                    continue;
                }

                if (!is_file($target) || (isset($link[2]) && !in_array($link[2], self::anchorsOf($target), true))) {
                    $broken[] = basename($page) . ": $link[0]";
                }
            }
        }

        static::assertSame([], $broken);
    }

    /**
     * The page without its blocks of code, where a comment looks like a heading.
     */
    private static function prose(string $page): string
    {
        return (string)preg_replace('/^```.*?^```$/ms', '', (string)file_get_contents($page));
    }

    /**
     * The anchors GitHub gives to the headings of a page.
     *
     * @return list<string>
     */
    private static function anchorsOf(string $page): array
    {
        preg_match_all('/^#{1,6} (.+)$/m', self::prose($page), $headings);

        $anchors = [];
        $seen    = [];

        foreach ($headings[1] as $heading) {
            $anchor = (string)preg_replace('/[^\p{L}\p{N}\s_-]/u', '', mb_strtolower($heading));
            $anchor = str_replace(' ', '-', $anchor);
            $count  = ($seen[$anchor] ?? 0);

            $seen[$anchor] = ($count + 1);
            $anchors[]     = $count === 0 ? $anchor : "$anchor-$count";
        }

        return $anchors;
    }
}
