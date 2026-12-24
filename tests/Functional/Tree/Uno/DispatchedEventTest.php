<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Tree\Uno;

use Fureev\Trees\Tests\Functional\AbstractFunctionalTreeTestCase;
use Fureev\Trees\Tests\Functional\Concerns\BuildsNodes;
use Fureev\Trees\Tests\models\v5\CategoryIsGoing;
use Fureev\Trees\Tests\models\v5\DispatchingCategory;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * `$dispatchesEvents` names a class to be dispatched ahead of the listeners of the model.
 */
class DispatchedEventTest extends AbstractFunctionalTreeTestCase
{
    use BuildsNodes;

    /**
     * @return class-string<DispatchingCategory>
     */
    protected static function modelClass(): string
    {
        return DispatchingCategory::class;
    }

    #[Test]
    #[TestWith(['delete', ['a1' => '6-7 L1 root', 'b' => '8-9 L1 root']])]
    #[TestWith(['deleteWithChildren', ['b' => '6-7 L1 root']])]
    public function anAnswerToItDoesNotMisplaceTheDelete(string $delete, array $left): void
    {
        $root = $this->node('root');
        $this->node('a1', $a = $this->node('a', $root));
        $this->node('b', $root);

        // Read before two nodes came in front of it.
        $a = $this->fresh($a);

        foreach (['y', 'x'] as $title) {
            static::model(['title' => $title])->prependTo($this->fresh($root))->save();
        }

        Event::listen(CategoryIsGoing::class, static fn() => 'an-answer');
        $a->$delete();

        static::assertSame(
            [
                'root' => (count($left) === 1) ? '1-8 L0 -' : '1-10 L0 -',
                ...$left,
                'y'    => '4-5 L1 root',
                'x'    => '2-3 L1 root',
            ],
            $this->shape()
        );
    }
}
