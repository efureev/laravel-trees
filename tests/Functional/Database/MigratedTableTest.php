<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Database;

use Fureev\Trees\Contracts\TreeModel;
use Fureev\Trees\Database\Migrate;
use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTestCase;
use Fureev\Trees\Tests\models\v5\AttributedCategory;
use Fureev\Trees\Tests\models\v5\Category;
use Fureev\Trees\Tests\models\v5\DocumentedUuidCategory;
use Fureev\Trees\Tests\models\v5\ListedUuidCategory;
use Fureev\Trees\Tests\models\v5\MultiCategory;
use Fureev\Trees\Tests\models\v5\OtherwiseDocumentedUuidCategory;
use Fureev\Trees\Tests\models\v5\OwnKeyCategory;
use Fureev\Trees\Tests\models\v5\PublicUuidCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tables an application may have, rather than the one the other tests make for themselves.
 */
class MigratedTableTest extends AbstractFunctionalTestCase
{
    #[Test]
    #[Group('K18')]
    #[Group('F73')]
    #[Group('fixes')]
    public function aTableInASchemaOfItsOwnGetsItsIndexes(): void
    {
        DB::statement('drop schema if exists shop cascade');
        DB::statement('create schema shop');

        $migrate = static fn(Blueprint $table) => new Migrate((new MultiCategory())->getTreeBuilder(), $table);

        Schema::create(
            'shop.nodes',
            static function (Blueprint $table) use ($migrate) {
                $table->id();
                $migrate($table)->buildColumns();
            }
        );
        static::assertEqualsCanonicalizing(
            [
                'nodes_pkey',
                'shop_nodes_lft_idx',
                'shop_nodes_parent_id_idx',
                'shop_nodes_rgt_idx',
            ],
            array_column(Schema::getIndexes('shop.nodes'), 'name')
        );

        Schema::table('shop.nodes', static fn(Blueprint $table) => $migrate($table)->dropColumns());
        static::assertSame(['id'], Schema::getColumnListing('shop.nodes'));

        DB::statement('drop schema shop cascade');
    }

    /**
     * Backs docs/Migration.md: the rows have a parent, and get their place from it.
     */
    #[Test]
    #[Group('K19')]
    public function aTableWithRowsBecomesATree(): void
    {
        Schema::create(
            'categories',
            static function (Blueprint $table) {
                $table->integerIncrements('id');
                $table->unsignedInteger('parent_id')->nullable();
                $table->string('title');
            }
        );
        // The child first: nothing but the parent tells who comes where.
        DB::table('categories')->insert([['title' => 'a1'], ['title' => 'root'], ['title' => 'a']]);
        DB::table('categories')->where('title', 'a1')->update(['parent_id' => 3]);
        DB::table('categories')->where('title', 'a')->update(['parent_id' => 2]);

        Schema::table(
            'categories',
            static function (Blueprint $table) {
                $table->unsignedInteger('lft')->default(0);
                $table->unsignedInteger('rgt')->default(0);
                $table->unsignedInteger('lvl')->default(0);

                $table->index('rgt', 'categories_rgt_idx');
                $table->index('parent_id', 'categories_parent_id_idx');
                $table->index(['lft', 'rgt'], 'categories_lft_idx');
            }
        );

        Category::fixTree();

        static::assertFalse((new HealthyChecker(Category::class))->isBroken());
        static::assertSame(['root', 'a', 'a1'], Category::query()->defaultOrder()->pluck('title')->all());

        Schema::table(
            'categories',
            static function (Blueprint $table) {
                $table->unsignedInteger('lft')->change();
                $table->unsignedInteger('rgt')->change();
                $table->unsignedInteger('lvl')->change();
            }
        );

        $this->expectException(QueryException::class);
        DB::table('categories')->insert(['title' => 'out of nowhere']);
    }

    /**
     * On a multi-tree model the root names the tree, and the rest follow it.
     */
    #[Test]
    #[Group('K19')]
    public function aTableWithRowsBecomesSeveralTrees(): void
    {
        Schema::create(
            'categories_multi',
            static function (Blueprint $table) {
                $table->integerIncrements('id');
                $table->string('title');
            }
        );
        DB::table('categories_multi')->insert([['title' => 'r1'], ['title' => 'r2'], ['title' => 'a1']]);

        Schema::table(
            'categories_multi',
            static function (Blueprint $table) {
                $tree = (new MultiCategory())->getTreeBuilder();
                $tree->left()->setDefault(0);
                $tree->right()->setDefault(0);
                $tree->level()->setDefault(0);
                $tree->tree()->setNullable();

                (new Migrate($tree, $table))->buildColumns();
            }
        );

        DB::table('categories_multi')->where('title', 'a1')->update(['parent_id' => 1]);
        DB::table('categories_multi')->whereNull('parent_id')->update(['tree_id' => DB::raw('id')]);

        MultiCategory::query()->fixMultiTree();

        static::assertFalse((new HealthyChecker(MultiCategory::class))->isBroken());
        static::assertSame(['r1', 'a1'], MultiCategory::byTree(1)->defaultOrder()->pluck('title')->all());
    }

    #[Test]
    #[Group('K20')]
    #[Group('F74')]
    #[Group('fixes')]
    public function theParentIsOfTheTypeOfTheKeyRatherThanOfAnotherId(): void
    {
        Schema::create(
            'public_uuid_categories',
            static function (Blueprint $table) {
                $table->integerIncrements('id');
                $table->uuid('uuid')->unique();
                $table->string('title');
                Migrate::columnsFromModel($table, PublicUuidCategory::class);
            }
        );

        $root = new PublicUuidCategory(['title' => 'root']);
        $root->saveAsRoot();
        $child = $root->children()->create(['title' => 'child']);

        static::assertSame(1, $child->fresh()->parentValue());
        static::assertNotEmpty($child->uuid);
    }

    /**
     * Whichever of the two comes first, Laravel learns the type of the key after the package has
     * had its turn. Backs docs/AdvancedTreeConfig.md.
     *
     * @param class-string<Model&TreeModel> $model
     */
    #[Test]
    #[Group('K20')]
    #[Group('F76')]
    #[Group('fixes')]
    #[TestWith([DocumentedUuidCategory::class])]
    #[TestWith([OtherwiseDocumentedUuidCategory::class])]
    #[TestWith([AttributedCategory::class])]
    #[TestWith([ListedUuidCategory::class])]
    public function theTypeOfTheKeyIsKnownInTime(string $model): void
    {
        Schema::create(
            (new $model())->getTable(),
            static function (Blueprint $table) use ($model) {
                $table->uuid((new $model())->getKeyName())->primary();
                $table->string('title');
                Migrate::columnsFromModel($table, $model);
            }
        );

        $isGenerated = (new $model())->usesUniqueIds();
        $new         = static fn(string $title) => new $model(
            ['title' => $title] + ($isGenerated ? [] : ['code' => Str::uuid7()->toString()])
        );

        $root = $new('root');
        $root->saveAsRoot();
        $child = $new('child');
        $child->appendTo($root)->save();
        $late            = $new('late');
        $late->parent_id = $child->getKey();
        $late->save();

        static::assertSame('uuid', Schema::getColumnType($root->getTable(), 'parent_id'));
        static::assertSame('string', $root->getCasts()['parent_id']);
        static::assertSame($root->getKey(), $child->fresh()->parentValue());
        static::assertTrue($child->isDirectChildOf($root));
        static::assertSame(['child', 'late'], $root->fresh()->descendants->pluck('title')->all());
    }

    /**
     * @param class-string<Model&TreeModel> $model
     * @param list<list<string>> $expected
     */
    #[Test]
    #[Group('K18')]
    #[TestWith([Category::class, [['lft', 'rgt'], ['parent_id'], ['rgt']]])]
    #[TestWith([MultiCategory::class, [['tree_id', 'lft', 'rgt'], ['tree_id', 'parent_id'], ['tree_id', 'rgt']]])]
    public function theIndexesCoverWhatIsLookedUp(string $model, array $expected): void
    {
        Schema::create('categories', static fn(Blueprint $table) => Migrate::columnsFromModel($table, $model));

        static::assertEqualsCanonicalizing($expected, array_column(Schema::getIndexes('categories'), 'columns'));
    }

    #[Test]
    #[Group('K20')]
    public function aKeyOfTheApplicationsOwnMakingIsAString(): void
    {
        Schema::create(
            'own_key_categories',
            static function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('title');
                // A string key is taken for a UUID, so the columns are written out.
                $table->string('parent_id')->nullable();
                $table->unsignedInteger('lft');
                $table->unsignedInteger('rgt');
                $table->unsignedInteger('lvl');
            }
        );

        $root = new OwnKeyCategory(['title' => 'root']);
        $root->saveAsRoot();
        $child = $root->children()->create(['title' => 'child']);

        static::assertStringStartsWith('node-', $child->getKey());
        static::assertSame($root->getKey(), $child->fresh()->parentValue());
        static::assertSame(['child'], $root->fresh()->descendants->pluck('title')->all());
    }
}
