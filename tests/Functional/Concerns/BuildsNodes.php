<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Concerns;

use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\models\v5\AbstractModel;

/**
 * Building a tree node by node and reading it back as text, so a test can state the whole shape
 * it expects in one line per node instead of a dozen assertions on single columns.
 */
trait BuildsNodes
{
    private function node(string $title, ?AbstractModel $parent = null): AbstractModel
    {
        $node = static::model(['title' => $title]);

        if ($parent === null) {
            $node->makeRoot()->save();
        } else {
            $node->appendTo($parent)->save();
        }

        return $node;
    }

    private function fresh(AbstractModel $node): AbstractModel
    {
        return $node->newQueryWithoutScopes()->findOrFail($node->getKey());
    }

    /**
     * Every row, trashed ones included, as `title => 'left-right level parent'`.
     *
     * @return array<string, string>
     */
    private function shape(): array
    {
        $rows   = static::model()->newQueryWithoutScopes()->orderBy('id')->get();
        $titles = $rows->pluck('title', 'id');

        return $rows
            ->mapWithKeys(
                static fn(AbstractModel $node) => [
                    $node->title => sprintf(
                        '%s%d-%d L%d %s%s',
                        $node->isMulti() ? "t{$node->treeValue()} " : '',
                        $node->leftValue(),
                        $node->rightValue(),
                        $node->levelValue(),
                        $node->parentValue() === null ? '-' : ($titles[$node->parentValue()] ?? '?'),
                        $node->getAttribute('deleted_at') === null ? '' : ' trashed'
                    ),
                ]
            )
            ->all();
    }

    private function assertHealthy(): void
    {
        static::assertSame([], array_filter((new HealthyChecker(static::modelClass()))->check()));
    }
}
