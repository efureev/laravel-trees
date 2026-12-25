<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Exceptions\Exception;
use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\Category;
use Fureev\Trees\Tests\models\v5\ObjectKeyCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The target of a write is read back, for its bounds may be out of date. What the application has
 * changed on it and not saved yet is not in the row, and must not be lost to it.
 */
class UnsavedEditsTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<Category>
     */
    protected static function modelClass(): string
    {
        return Category::class;
    }

    #[Test]
    #[Group('K16')]
    #[Group('F62')]
    #[Group('fixes')]
    #[TestWith([true])]
    #[TestWith([false])]
    public function theTargetKeepsWhatIsStillToBeSaved(bool $isNew): void
    {
        $root   = $this->node('root');
        $target = $this->node('target', $root);
        $node   = $isNew ? static::model(['title' => 'node']) : $this->node('node', $root);

        // Another object has moved the target meanwhile, and written to it.
        static::model(['title' => 'first'])->prependTo($this->fresh($root))->save();
        $this->fresh($target)->forceFill(['path' => ['theirs']])->save();

        $target->title  = 'edited';
        $target->params = ['mine' => 1];
        $node->appendTo($target)->save();

        static::assertSame('edited', $target->title);
        static::assertSame(['mine' => 1], $target->params);
        static::assertSame(['theirs'], $target->path);
        static::assertSame(['title', 'params'], array_keys($target->getDirty()));

        $target->save();

        static::assertSame(
            [
                'root'   => '1-8 L0 -',
                'edited' => '4-7 L1 root',
                'node'   => '5-6 L2 edited',
                'first'  => '2-3 L1 root',
            ],
            $this->orderedShape(['root', 'edited', 'node', 'first'])
        );
        $this->assertHealthy();
    }

    /**
     * Where the target is comes from its row, whatever the model says.
     */
    #[Test]
    #[Group('K16')]
    public function thePlaceOfTheTargetIsNotAnEdit(): void
    {
        $root   = $this->node('root');
        $target = $this->node('target', $root);
        $node   = $this->node('node', $root);

        $target->forceFill(['lft' => 100, 'rgt' => 200, 'lvl' => 7]);
        $node->appendTo($target)->save();

        static::assertSame('2-5 L1 root', $this->shape()['target']);
        static::assertSame('3-4 L2 target', $this->shape()['node']);
        static::assertFalse($target->isDirty());
        $this->assertHealthy();
    }

    /**
     * @param list<string> $titles
     *
     * @return array<string, string>
     */
    private function orderedShape(array $titles): array
    {
        return array_replace(array_flip($titles), $this->shape());
    }

    /**
     * The key is an edit like any other: until it is written, the row goes by the one it has.
     */
    #[Test]
    #[Group('K16')]
    public function aKeyStillToBeSavedIsNotTheOneOfTheRow(): void
    {
        $root = $this->node('root');
        $a    = $this->fresh($this->node('a', $root));
        $b    = $this->fresh($this->node('b', $root));

        $b->id = 500;
        $b->appendTo($a)->save();
        static::assertSame('3-4 L2 a', $this->shape()['b']);
        static::assertSame(500, $this->fresh($b)->getKey());

        $a->id = 600;
        static::model(['title' => 'c'])->appendTo($a)->save();
        static::assertSame('5-6 L2 a', $this->shape()['c']);
        static::assertSame(600, $a->getKey());
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K16')]
    public function theChildrenGoByTheKeyOfTheRow(): void
    {
        $root = $this->node('root');

        foreach (['a', 'b'] as $title) {
            $this->node("$title-child", $this->node($title, $this->fresh($root)));
        }

        $a = static::model()->newQuery()->where('title', 'a')->firstOrFail();
        $b = static::model()->newQuery()->where('title', 'b')->firstOrFail();

        $a->id = 500;
        $a->moveChildrenToParent();
        $b->id = 600;
        $b->delete();

        static::assertSame(
            [
                'root'    => '1-8 L0 -',
                'a'       => '2-3 L1 root',
                'a-child' => '4-5 L1 root',
                'b-child' => '6-7 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * To Eloquent the old key is the original one until the save is over. The row has the new one
     * by the time the listeners hear of it.
     */
    #[Test]
    #[Group('K16')]
    #[TestWith(['updated', 500])]
    #[TestWith(['saved', 500])]
    #[TestWith(['saved', '500'])]
    public function aListenerFindsTheRowUnderItsNewKey(string $event, int|string $key): void
    {
        $a = $this->node('a', $this->node('root'));
        $this->node('child', $a);
        $a = $this->fresh($a);

        Category::$event(
            static function (Category $node) {
                if (($node->rightValue() - $node->leftValue()) > 1) {
                    $node->moveChildrenToParent();
                }
            }
        );
        // The foreign key would do it, with `on update cascade`.
        Category::query()->where('title', 'child')->toBase()->update(['parent_id' => 500]);

        $a->id = $key;
        $a->save();

        static::assertSame(
            [
                'root'  => '1-6 L0 -',
                'child' => '4-5 L1 root',
                'a'     => '2-3 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * A copy made of a clone remembers the key of the row it was read from.
     */
    #[Test]
    #[Group('K16')]
    #[TestWith(['save'])]
    #[TestWith(['saveOrIgnore'])]
    public function aCopyDoesNotWriteToTheRowItWasReadFrom(string $save): void
    {
        $root   = $this->node('root');
        $source = $this->fresh($this->node('source', $root));
        $this->node('child', $source);
        $isDone = false;
        Category::creating(
            function (Category $node) use (&$isDone, $root) {
                if (!$isDone && $node->title === 'copy') {
                    $isDone = true;
                    $this->node('meanwhile', $this->fresh($root));
                }
            }
        );
        Category::created(static fn(Category $node) => $node->title === 'copy' ? $node->removeDescendants() : null);

        $copy         = clone $source;
        $copy->exists = false;
        unset($copy->id);
        $copy->fill(['title' => 'copy'])->appendTo($root)->$save();

        static::assertSame(
            [
                'root'      => '1-10 L0 -',
                'source'    => '2-5 L1 root',
                'child'     => '3-4 L2 source',
                'meanwhile' => '6-7 L1 root',
                'copy'      => '8-9 L1 root',
            ],
            $this->shape()
        );
    }

    /**
     * The key it remembers makes it no node that is there: beside the source is a place like any other.
     */
    #[Test]
    #[Group('K16')]
    #[TestWith(['insertAfter', ['id', 'parent_id', 'lft', 'rgt', 'lvl'], false, '6-7 L1 root'])]
    #[TestWith(['insertBefore', ['id', 'parent_id', 'lft', 'rgt', 'lvl'], false, '4-5 L1 root'])]
    #[TestWith(['insertAfter', ['id'], false, '6-7 L1 root'])]
    #[TestWith(['insertAfter', ['id'], true, '5-6 L2 a'])]
    #[TestWith(['insertBefore', ['id'], true, '3-4 L2 a'])]
    public function aCopyFindsItsPlaceBesideItsSource(
        string $where,
        array $without,
        bool $isSourceMoved,
        string $place
    ): void {
        $root   = $this->node('root');
        $a      = $this->node('a', $root);
        $source = $this->fresh($this->node('source', $root));

        $copy         = clone $source;
        $copy->exists = false;

        foreach ($without as $column) {
            unset($copy->$column);
        }

        if ($isSourceMoved) {
            $source->appendTo($this->fresh($a))->save();
        }

        $copy->fill(['title' => 'copy'])->$where($source)->save();

        static::assertSame($place, $this->shape()['copy']);
        $this->assertHealthy();
    }

    #[Test]
    #[Group('K16')]
    #[TestWith(['appendTo'])]
    #[TestWith(['prependTo'])]
    public function aNodeKnowsItselfUnderItsNewKey(string $where): void
    {
        $same = $this->node('node', $this->node('root'));
        $node = $this->fresh($same);

        $node->id = 500;

        try {
            $node->$where($same)->save();
            static::fail('A node can not be its own parent.');
        } catch (Exception $e) {
            static::assertSame('Can not move a node when the target node is same.', $e->getMessage());
        }

        static::assertSame(['root' => '1-4 L0 -', 'node' => '2-3 L1 root'], $this->shape());

        // Beside itself is where it is.
        $node     = $this->fresh($same);
        $node->id = 500;
        $node->insertBefore($same)->save();
        static::assertSame(['root' => '1-4 L0 -', 'node' => '2-3 L1 root'], $this->shape());
        static::assertSame(500, $this->fresh($node)->id);
    }

    /**
     * What a key is cast to is no concern of the table's.
     */
    #[Test]
    #[Group('K16')]
    public function aKeyMayBeAnObject(): void
    {
        $root = $this->node('root');
        $this->node('a', $root);
        $b = $this->node('b', $root);

        $a = ObjectKeyCategory::query()->where('title', 'a')->firstOrFail();
        $b = ObjectKeyCategory::query()->findOrFail($b->getKey());

        $a->id = '500';
        $a->save();
        $b->appendTo($a)->save();

        static::assertSame(['root' => '1-6 L0 -', 'b' => '3-4 L2 a', 'a' => '2-5 L1 root'], $this->shape());

        $a->delete();

        static::assertSame(['root' => '1-4 L0 -', 'b' => '2-3 L1 root'], $this->shape());
    }
}
