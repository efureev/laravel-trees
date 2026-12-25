<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\UseCases\Cases;

use Fureev\Trees\Collection;
use Fureev\Trees\Table;
use Fureev\Trees\Tests\Functional\UseCases\Forest;
use Fureev\Trees\Tests\models\v5\AbstractModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;

trait Collecting
{
    private const string SHELF = 'root(a(a1 a2) b(b1(b11)) c)';

    /**
     * What `children` holds, all the way down, as an outline.
     *
     * @param iterable<AbstractModel> $nodes
     */
    private function linked(iterable $nodes): string
    {
        $drawn = [];

        foreach ($nodes as $node) {
            static::assertTrue($node->relationLoaded('children'));
            $below   = $this->linked($node->children);
            $drawn[] = $node->title . ($below === '' ? '' : "($below)");
        }

        return implode(' ', $drawn);
    }

    private function shelf(): Collection
    {
        $this->plant(self::SHELF);

        return static::model()->newQuery()
            ->whereIn('title', Forest::parse(self::SHELF)->titles())
            ->defaultOrder()
            ->get();
    }

    /**
     * The last column of a printed table. The others hold keys, and a UUID may well contain `a1`.
     *
     * @return list<string>
     */
    private function labels(string $printed): array
    {
        preg_match_all('/\|\s*(\w+)\s*\|\s*$/m', $printed, $matches);

        return array_values(array_diff($matches[1], ['Label']));
    }

    #[Test]
    #[Group('T01')]
    public function aFlatResultBecomesATree(): void
    {
        $nodes = $this->shelf();
        static::model()->getConnection()->flushQueryLog();

        $tree = $nodes->toTree();

        static::assertSame(self::SHELF, $this->linked($tree));
        static::assertSame([1, 8], [$tree->count(), $tree->totalCount()]);
        static::assertSame([], static::model()->getConnection()->getQueryLog());
    }

    #[Test]
    #[Group('T02')]
    public function aBranchOfAFlatResultBecomesATree(): void
    {
        $nodes = $this->shelf();
        $b     = $this->node('b');

        static::assertSame('b1(b11)', $this->linked($nodes->toTree($b)));
        static::assertSame('b1(b11)', $this->linked($nodes->toTree($b->getKey())));
        static::assertSame('b1(b11)', $this->linked($nodes->toTree((string)$b->getKey())));
        static::assertSame('', $this->linked($nodes->toTree($this->absentKey())));
    }

    #[Test]
    #[Group('T03')]
    public function theTreeIsWalkedBackUpWithoutAQuery(): void
    {
        $tree = $this->shelf()->toTree(setParentRelations: true);
        static::model()->getConnection()->flushQueryLog();

        $b11 = $tree->first()->children[1]->children[0]->children[0];

        static::assertSame('b11', $b11->title);
        static::assertSame('root', $b11->parent->parent->parent->title);
        static::assertNull($b11->parent->parent->parent->parent);
        static::assertSame([], static::model()->getConnection()->getQueryLog());
    }

    #[Test]
    #[Group('T04')]
    public function aFewDeepNodesBecomeBreadcrumbs(): void
    {
        $this->plant(self::SHELF);
        $found = static::model()->newQuery()->whereIn('title', ['a2', 'b11'])->defaultOrder()->get();
        static::model()->getConnection()->flushQueryLog();

        static::assertSame('root(a(a2) b(b1(b11)))', $this->linked($found->toBreadcrumbs()));
        static::assertCount(1, static::model()->getConnection()->getQueryLog());
    }

    #[Test]
    #[Group('T05')]
    public function theRootsAreToldFromTheRest(): void
    {
        static::assertSame(['root'], $this->titles($this->shelf()->getRoots()));

        $found = static::model()->newQuery()->whereIn('title', ['a', 'b11'])->get();
        static::assertSame([], $this->titles($found->getRoots()));
    }

    #[Test]
    #[Group('T06')]
    public function anEmptyResultStaysEmpty(): void
    {
        $this->plant();
        $nothing = static fn() => static::model()->newQuery()->where('title', 'nobody')->get();

        static::assertCount(0, $nothing()->toTree());
        static::assertCount(0, $nothing()->toBreadcrumbs());
        static::assertCount(0, $nothing()->linkNodes());
        static::assertCount(0, $nothing()->getRoots());
    }

    #[Test]
    #[Group('T07')]
    public function aTreeIsPrintedAsATable(): void
    {
        $nodes = $this->shelf();
        $root  = $this->node('root');

        $tables = [
            Table::fromModel($root),
            Table::fromTree($nodes->toTree()),
            Table::fromQuery($root->newNestedSetQuery()->treeCondition()->defaultOrder()),
        ];

        foreach ($tables as $table) {
            $output = new BufferedOutput();
            $table->setExtraColumns(['title' => 'Label'])->setOffset('..')->draw($output);
            $printed = $output->fetch();

            static::assertSame(['root', 'a', 'a1', 'a2', 'b', 'b1', 'b11', 'c'], $this->labels($printed), $printed);
            static::assertStringContainsString('Total nodes: 8', $printed);
        }
    }

    #[Test]
    #[Group('T08')]
    public function theNodesInBetweenAreFetchedAndLinked(): void
    {
        $this->plant(self::SHELF);
        $found = static::model()->newQuery()->whereIn('title', ['root', 'b11'])->get();

        $found->fillMissingIntermediateNodes();

        static::assertEqualsCanonicalizing(['root', 'b', 'b1', 'b11'], $this->titles($found));
        $found->linkNodes();
        static::assertSame('root(b(b1(b11)))', $this->linked($found->getRoots()));
    }

    #[Test]
    #[Group('T09')]
    #[Group('F47')]
    #[Group('fixes')]
    public function aTableIsMadeOfACollectionAtHand(): void
    {
        $output = new BufferedOutput();

        Table::fromModel($this->shelf()->first())
            ->setCollection($this->node('b')->newCollection([$this->node('b')])->toTree($this->node('root')))
            ->setExtraColumns(['title' => 'Label'])
            ->hideLevel()
            ->setOutput($output)
            ->draw();
        $printed = $output->fetch();

        static::assertSame(['b'], $this->labels($printed), $printed);
        static::assertStringContainsString('Total nodes: 1', $printed);
    }

    #[Test]
    #[Group('T10')]
    #[Group('F72')]
    #[Group('fixes')]
    public function aBranchIsPrintedAsATable(): void
    {
        $this->plant(self::SHELF);

        foreach (['b' => ['b', 'b1', 'b11'], 'c' => ['c']] as $title => $labels) {
            $output = new BufferedOutput();
            Table::fromModel($this->node($title))->setExtraColumns(['title' => 'Label'])->draw($output);
            $printed = $output->fetch();

            static::assertSame($labels, $this->labels($printed), $printed);
            static::assertStringContainsString('Total nodes: ' . count($labels), $printed);
        }
    }
}
