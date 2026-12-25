<?php

declare(strict_types=1);

namespace Fureev\Trees;

use Fureev\Trees\Config\Helper;
use Fureev\Trees\Contracts\TreeModel;
use Illuminate\Console\BufferedConsoleOutput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Symfony\Component\Console\Helper\Table as SymfonyTable;
use Symfony\Component\Console\Output\OutputInterface;

final class Table
{
    protected string $offset = "    ";

    protected OutputInterface $output;

    protected ?Collection $collection = null;

    protected bool $showLevel = true;

    protected string $driverClass = SymfonyTable::class;

    protected ?SymfonyTable $driver = null;

    public function draw(?OutputInterface $output = null): void
    {
        // Only when there is none yet: one set beforehand used to be replaced by an empty buffer.
        if ($output !== null || !isset($this->output)) {
            $this->setOutput($output);
        }

        $this->render();
    }

    public function setOutput(?OutputInterface $output = null): self
    {
        $this->output = ($output ?? new BufferedConsoleOutput());

        return $this;
    }

    public function setOffset(string $offset): self
    {
        $this->offset = $offset;

        return $this;
    }

    protected array $columns = [];

    public function setExtraColumns(array $columns): self
    {
        $this->columns = $columns;

        return $this;
    }

    public function setCollection(Collection $collection): self
    {
        $this->collection = $collection;

        return $this;
    }

    public function hideLevel(): self
    {
        $this->showLevel = false;

        return $this;
    }

    protected function render(): void
    {
        $this->driver = Helper::instance($this->driverClass, $this->output);
        $this->driver->setHeaders($this->getColumnLabel());

        if ($this->collection) {
            $this->addRow($this->collection);
        }

        $this->driver->setFooterTitle('Total nodes: ' . ($this->collection?->totalCount() ?? 0));
        $this->driver->render();
    }

    protected function getExtraColumnLabel(): array
    {
        if (Arr::isAssoc($this->columns)) {
            return array_values($this->columns);
        }

        return $this->columns;
    }

    protected function getColumnLabel(): array
    {
        return [
            ...array_values($this->requiredColumnNames()),
            ...$this->getExtraColumnLabel(),
        ];
    }

    /**
     * The column names to read off each node — the extra ones only. `level` and `ID` are added
     * separately by `buildRowData()`.
     *
     * Deliberately uncached. It used to be memoised into a `static` declared inside the wrapper
     * that has since gone, so the cache lasted for the whole process and never invalidated: the
     * second table built in one request rendered the first one's columns. Caching it per object
     * was measured and made no difference — on a 5001-node render this is 0.5 ms out of 218,
     * inside the run-to-run spread.
     */
    protected function getExtraColumnNames(): array
    {
        if (Arr::isAssoc($this->columns)) {
            return array_keys($this->columns);
        }

        return $this->columns;
    }

    protected function requiredColumnNames(): array
    {
        $columns = [
            'level' => 'Level',
            'id'    => 'ID',
        ];

        return $this->showLevel ? $columns : array_diff_key($columns, ['level' => true]);
    }

    protected function getColumnValues(Model $node): array
    {
        return array_map(static fn(string $column) => $node->$column, $this->getExtraColumnNames());
    }

    /**
     * @param Model&TreeModel $node
     */
    protected function buildRowData(Model $node, int $level): array
    {
        $id          = $node->getKey();
        $values      = $this->getColumnValues($node);
        $indentation = str_repeat($this->offset, $level);

        $children = $node->getRelation('children');
        if (!$children instanceof Collection) {
            $children = new Collection();
        }

        $hasChildren = !$children->isEmpty();
        $sign        = $hasChildren ? '+' : '-';

        return [
            ...($this->showLevel ? [$level] : []),
            "$indentation $sign $id",
            ...$values,
        ];
    }

    private function addRow(Collection $tree): void
    {
        /** @var Model&TreeModel $node */
        foreach ($tree as $node) {
            if (!Helper::isTreeNode($node)) {
                continue;
            }

            $level = $node->levelValue();
            $row   = $this->buildRowData($node, $level);

            $this->driver->addRow($row);

            $children = $node->getRelation('children');
            if ($children instanceof Collection && !$children->isEmpty()) {
                $this->addRow($children);
            }
        }
    }

    /**
     * Run the query and render what it returns.
     *
     * Static, like the two factories beside it. It used to be the odd one out, which made
     * `Table::fromQuery(...)` — the form anyone writes by analogy — a fatal error rather than a
     * mistake with a message. Reaching it through an instance still works, because PHP allows a
     * static method to be called that way; what no longer carries over is configuration applied
     * before the call, since the table is built here rather than configured in place.
     */
    public static function fromQuery(QueryBuilderV2 $query): self
    {
        return new self()->setCollection($query->get()->toTree());
    }

    public static function fromModel(Model $model): self
    {
        if (!Helper::isTreeNode($model)) {
            throw new InvalidArgumentException('Model must be a node.');
        }

        $nodes = $model->newNestedSetQuery()->descendantsQuery(null, true)->get();

        // The parent of the top node of a branch is not among them, so it is asked for by name.
        return self::fromTree($nodes->toTree($nodes->find($model->getKey())?->parentValue()));
    }

    public static function fromTree(Collection $collection): self
    {
        return new self()->setCollection($collection);
    }
}
