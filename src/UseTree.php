<?php

declare(strict_types=1);

namespace Fureev\Trees;

use Fureev\Trees\Config\Builder;
use Fureev\Trees\Config\Config;
use Fureev\Trees\Config\FieldType;
use Fureev\Trees\Exceptions\Exception;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @method static QueryBuilderV2<static> byTree(int|string $treeId)
 * @method static QueryBuilderV2<static> root()
 * @method static QueryBuilderV2<static> parentsByModelId(string|int $modelId, ?int $level=null, bool $andSelf=false)
 *
 * @mixin QueryBuilderV2<static>
 * @mixin Model
 */
trait UseTree
{
    /** @use UseNestedSet<TModel> */
    use UseNestedSet;
    use UseConfigShorter;

    private Config $tree_config__;

    public function initializeUseTree(): void
    {
        $this->settleDeclaredKey();
        $this->rebuildTreeConfig();
        $this->mergeTreeCasts();
    }

    /**
     * Get the unique identifiers for this model.
     *
     * @return array<string>
     */
    #[\Override]
    public function uniqueIds()
    {
        return [$this->getKeyName()];
    }

    /**
     * Merge tree-specific attribute casts with the model's casts.
     */
    protected function mergeTreeCasts(): void
    {
        $casts = [
            (string)$this->levelAttribute()  => 'integer',
            (string)$this->leftAttribute()   => 'integer',
            (string)$this->rightAttribute()  => 'integer',
            (string)$this->parentAttribute() => $this->getKeyType(),
        ];

        $treeAttribute = $this->treeAttribute();
        if ($treeAttribute !== null) {
            $casts[(string)$treeAttribute] = $treeAttribute->type()->toModelCast();
        }

        $this->mergeCasts($casts);
    }

    /**
     * @throws Exception
     */
    public function getTreeBuilder(): Builder
    {
        $builder = static::buildTree();
        $parent  = $builder->parent();
        $keyType = $this->resolveFieldType();

        // The key says "an integer" and nothing about its width, so a width the model asked for
        // stands: a table keyed by `$table->id()` needs a big integer here.
        if (!$keyType->isInteger() || !$parent->type()->isInteger()) {
            $parent->setType($keyType);
        }

        return $builder;
    }

    private function resolveFieldType(): FieldType
    {
        $keyType = $this->getKeyType();
        $traits  = class_uses_recursive($this);

        // The traits make ids for the columns they are told to, and the key need not be one of them:
        // an integer key next to a public `uuid` is an integer still.
        if ($this->usesUniqueIds() && in_array($this->getKeyName(), $this->uniqueIds(), true)) {
            return match (true) {
                isset($traits[HasUlids::class]) => FieldType::ULID,
                isset($traits[HasUuids::class]) => FieldType::UUID,
                default                         => FieldType::fromString($keyType),
            };
        }

        return FieldType::fromString($keyType);
    }

    /**
     * Let the key be what it will be once the model is set up.
     *
     * Laravel learns of it from two places that may have their turn after the package had its own:
     * the trait for unique ids, when it is named after this one, and the `Table` attribute. Until
     * then the key is an integer called `id`, and a parent column that is cast to one loses what a
     * UUID holds. Both are idempotent: Laravel does the same once more.
     */
    private function settleDeclaredKey(): void
    {
        if (method_exists($this, 'initializeHasUniqueStringIds')) {
            $this->initializeHasUniqueStringIds();
        }

        $table = static::resolveClassAttribute(Table::class);

        if ($this->primaryKey === 'id' && is_string($table?->key)) {
            $this->primaryKey = $table->key;
        }

        if ($this->keyType === 'int' && $table?->keyType !== null) {
            $this->keyType = $table->keyType;
        }
    }

    /**
     * @throws Exception
     */
    public function getTreeConfig(): Config
    {
        return $this->tree_config__ ??= $this->getTreeBuilder()->build($this);
    }

    /**
     * @throws Exception
     */
    protected function rebuildTreeConfig(): void
    {
        $this->tree_config__ = $this->getTreeBuilder()->build($this);
    }

    protected static function buildTree(): Builder
    {
        return Builder::default();
    }
}
