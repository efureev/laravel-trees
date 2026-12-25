<?php

declare(strict_types=1);

namespace Fureev\Trees\Database;

use Fureev\Trees\Config\Builder;
use Fureev\Trees\Exceptions\InvalidConfigException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;

final readonly class Migrate
{
    public function __construct(
        protected Builder $builder,
        protected Blueprint $table
    ) {
    }

    /**
     * @throws InvalidConfigException
     */
    public static function columnsFromModel(
        Blueprint $table,
        Model|string $model,
        bool $excludeTreeCol = false
    ): Builder {
        $instance = is_string($model) ? new $model() : $model;

        if (!method_exists($instance, 'getTreeBuilder')) {
            throw new InvalidConfigException('Model does not implement tree structure');
        }

        $builder = $instance->getTreeBuilder();
        new self($builder, $table)->buildColumns($excludeTreeCol);

        return $builder;
    }

    /**
     * Add default nested set columns to the table. Also create an index.
     */
    public function buildColumns(bool $excludeTreeCol = false): void
    {
        $this->addTreeColumns($excludeTreeCol);
        $this->buildIndexes();
    }

    /**
     * Adds tree structure columns to the table.
     */
    private function addTreeColumns(bool $excludeTreeCol): void
    {
        foreach ($this->builder->columnsList() as $attribute) {
            if ($excludeTreeCol && $attribute->name()->isTreeType()) {
                continue;
            }

            $this->table->{$attribute->type()->value}($attribute->columnName())
                ->default($attribute->default())
                ->nullable($attribute->nullable());
        }
    }


    private function buildIndexes(): void
    {
        foreach ($this->builder->columnIndexes() as $indexName => $columns) {
            $this->createIndex($indexName, (array)$columns);
        }
    }

    /**
     * Creates a single index, adding tree column for multi-tree structures.
     *
     * @param string $indexName Base name for the index
     * @param array $columns Columns to include in the index
     */
    private function createIndex(string $indexName, array $columns): void
    {
        if ($this->builder->isMulti()) {
            array_unshift($columns, $this->builder->tree()->columnName());
        }

        $this->table->index($columns, $this->indexName($indexName));
    }

    /**
     * Index name shared by creation and removal: the two must not drift apart, or
     * rolling a migration back fails with "index does not exist".
     */
    private function indexName(string $indexName): string
    {
        // A table in a schema of its own is `schema.table`, and an index can not be named that way.
        return str_replace('.', '_', $this->table->getTable()) . "_{$indexName}_idx";
    }


    /**
     * Drops all nested set columns and their indexes.
     */
    public function dropColumns(): void
    {
        $this->dropTreeIndexes();
        $this->dropTreeColumns();
    }

    /**
     * Drops all tree structure indexes.
     */
    private function dropTreeIndexes(): void
    {
        foreach (array_keys($this->builder->columnIndexes()) as $indexName) {
            $this->table->dropIndex($this->indexName($indexName));
        }
    }

    /**
     * Drops all tree structure columns.
     */
    private function dropTreeColumns(): void
    {
        $this->table->dropColumn($this->builder->columnsNames());
    }
}
