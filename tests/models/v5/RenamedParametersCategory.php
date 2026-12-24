<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

/**
 * Overrides the two protected methods that write bounds, with parameter names of its own.
 */
class RenamedParametersCategory extends AbstractModel
{
    /** @var array<int, string> */
    public static array $calls = [];

    protected $fillable = ['title'];

    protected $table = 'categories';

    protected function insertNode(int $target, int $down = 0): void
    {
        static::$calls[] = 'insert';

        parent::insertNode($target, $down);
    }

    protected function moveNode(int $target, int $down = 0): void
    {
        static::$calls[] = 'move';

        parent::moveNode($target, $down);
    }
}
