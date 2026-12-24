<?php

declare(strict_types=1);

namespace Fureev\Trees\Healthy;

use Fureev\Trees\Config\Helper;
use Fureev\Trees\Exceptions\Exception;
use Illuminate\Database\Eloquent\Model;

final readonly class HealthyChecker
{
    /** @var array<int, class-string<AbstractCheck>> */
    private const array CHECKS = [
        OddnessCheck::class,
        DuplicatesCheck::class,
        WrongParentCheck::class,
        MissingParentCheck::class,
        RangeCheck::class,
        RootCheck::class,
    ];

    private Model $model;

    /**
     * Takes the model to check, or the name of its class.
     *
     * A model handed over is kept as it is — see AbstractCheck for why reducing it to a class
     * name threw away the connection and the scope values it carried.
     */
    public function __construct(Model|string $model)
    {
        $model = $model instanceof Model ? $model : Helper::instance($model);

        if (!Helper::isTreeNode($model)) {
            throw new Exception('Model should be a Tree Node');
        }

        $this->model = $model;
    }

    /**
     * Get statistics of errors of the tree.
     *
     * @return array<string, int>
     */
    public function check(): array
    {
        $checks = [];

        foreach (self::CHECKS as $check) {
            $checks[class_basename($check)] = new $check($this->model)->check();
        }

        return $checks;
    }

    /**
     * Get the number of total errors of the tree.
     */
    public function getTotalErrors(): int
    {
        return array_sum($this->check());
    }

    /**
     * Get whether the tree is broken.
     */
    public function isBroken(): bool
    {
        return $this->getTotalErrors() > 0;
    }
}
