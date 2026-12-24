<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases;

/**
 * Trees as plain arrays: what a move or a delete has to come to, worked out without a single
 * bound. The use cases compare the table with it.
 *
 * Written and read as text: `root(a(a1 a2) b)` is a root with two children, the first of which
 * has two of its own. Several trees are separated by a space.
 */
final class Forest
{
    /**
     * @param array<string, list<string>> $children titles by the title of the parent, the roots under ''
     */
    private function __construct(private array $children)
    {
    }

    public static function parse(string $outline): self
    {
        $children = ['' => []];
        $path     = [''];
        $last     = '';

        foreach (self::tokens($outline) as $token) {
            if ($token === '(') {
                $path[] = $last;
            } elseif ($token === ')') {
                array_pop($path);
            } else {
                $children[array_last($path)][] = $token;
                $children[$token] = [];
                $last = $token;
            }
        }

        return new self($children);
    }

    /**
     * @return list<string> titles and brackets, in the order they are written
     */
    private static function tokens(string $outline): array
    {
        preg_match_all('/[()]|[^() ]+/', $outline, $matches);

        return $matches[0];
    }

    /**
     * @return list<string> one outline per tree, in the order of the alphabet
     */
    public function trees(): array
    {
        $trees = array_map($this->render(...), $this->children['']);
        sort($trees);

        return $trees;
    }

    /**
     * @return list<string> parents before their children
     */
    public function titles(): array
    {
        return array_merge(...array_map($this->branch(...), $this->children['']));
    }

    /**
     * @return list<string> the node and everything below it
     */
    public function branch(string $title): array
    {
        return array_merge([$title], ...array_map($this->branch(...), $this->children[$title]));
    }

    public function parentOf(string $title): string
    {
        return (string)array_find_key(
            $this->children,
            static fn(array $children) => in_array($title, $children, true)
        );
    }

    public function isRoot(string $title): bool
    {
        return $this->parentOf($title) === '';
    }

    /**
     * @param string $how the method of the model that asks for the place
     */
    public function move(string $title, string $how, string $target): self
    {
        $forest = $this->isKnown($title) ? $this->without($title) : clone $this;
        $beside = str_starts_with($how, 'insert');
        $parent = $beside ? $forest->parentOf($target) : $target;
        $row    = $forest->children[$parent];

        $at = match ($how) {
            'appendTo'     => count($row),
            'prependTo'    => 0,
            'insertBefore' => (int)array_search($target, $row, true),
            'insertAfter'  => ((int)array_search($target, $row, true) + 1),
        };

        array_splice($row, $at, 0, [$title]);
        $forest->children[$parent] = $row;
        $forest->children         += [$title => []];

        return $forest;
    }

    /**
     * The node is gone, and everything below it.
     */
    public function cut(string $title): self
    {
        $forest           = $this->without($title);
        $forest->children = array_diff_key($forest->children, array_flip($this->branch($title)));

        return $forest;
    }

    /**
     * The node is a leaf now, and its children follow it one level up.
     */
    public function lift(string $title): self
    {
        $forest = clone $this;
        $parent = $forest->parentOf($title);
        $row    = $forest->children[$parent];
        $at     = (int)array_search($title, $row, true);

        array_splice($row, ($at + 1), 0, $forest->children[$title]);
        $forest->children[$parent] = $row;
        $forest->children[$title]  = [];

        return $forest;
    }

    private function isKnown(string $title): bool
    {
        return array_key_exists($title, $this->children);
    }

    private function without(string $title): self
    {
        $forest = clone $this;
        $parent = $forest->parentOf($title);

        $forest->children[$parent] = array_values(array_diff($forest->children[$parent], [$title]));

        return $forest;
    }

    private function render(string $title): string
    {
        $children = array_map($this->render(...), $this->children[$title]);

        return $title . ($children === [] ? '' : '(' . implode(' ', $children) . ')');
    }
}
