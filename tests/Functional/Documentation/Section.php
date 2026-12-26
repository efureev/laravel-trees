<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation;

/**
 * A part of a page under one heading: what it starts from, what it does and what comes of it.
 */
final class Section
{
    /**
     * @param list<array{string, string}> $blocks the language and the content of each block of code
     */
    private function __construct(
        public readonly string $title,
        public readonly string $model,
        public readonly string $before,
        public readonly array $blocks,
        public readonly bool $isBroken,
        public readonly bool $isStamped
    ) {
    }

    /**
     * @return array<string, self> by the heading
     */
    public static function allOf(string $path): array
    {
        [
            $intro,
            $parts,
        ] = self::split((string)file_get_contents($path));

        $model  = (self::directive('model', $intro) ?? 'Category');
        $before = (array_column(self::blocks($intro), 1, 0)['text'] ?? Outline::EMPTY);

        $sections = [];

        foreach ($parts as $title => $body) {
            $blocks = self::blocks($body);
            $own    = (($blocks[0][0] ?? '') === 'text') ? array_shift($blocks)[1] : null;

            $sections[$title] = new self(
                $title,
                (self::directive('model', $body) ?? $model),
                ($own ?? $before),
                $blocks,
                str_contains($body, '<!-- broken -->'),
                str_contains($body, '<!-- stamped -->')
            );
        }

        return $sections;
    }

    /**
     * @return array{string, array<string, string>}
     */
    private static function split(string $page): array
    {
        $chunks = preg_split('/^## (.+)$/m', $page, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $intro  = (string)array_shift($chunks);
        $parts  = [];

        foreach (array_chunk($chunks, 2) as [$title, $body]) {
            $parts[$title] = $body;
        }

        return [
            $intro,
            $parts,
        ];
    }

    private static function directive(string $name, string $text): ?string
    {
        return preg_match("/<!-- $name: (\w+) -->/", $text, $match) === 1 ? $match[1] : null;
    }

    /**
     * @return list<array{string, string}>
     */
    private static function blocks(string $text): array
    {
        preg_match_all('/^```(php|text|console)\n(.*?)\n```$/ms', $text, $matches, PREG_SET_ORDER);

        return array_map(static fn(array $match) => [$match[1], $match[2]], $matches);
    }

    /**
     * Does it say what has to come of it, or is it there to be read?
     */
    public function isChecked(): bool
    {
        foreach ($this->blocks as [$language, $content]) {
            if ($language !== 'php' || preg_match('~;\s*// (=>|throws) ~', $content) === 1) {
                return true;
            }
        }

        return false;
    }
}
