<?php

declare(strict_types=1);

namespace Fureev\Trees\Config;

final readonly class Config
{
    public function __construct(
        public bool $isSoftDelete,
        public string $childrenHandlerOnDelete,
        public string $deleterWithChildren,
        public Attribute $left,
        public Attribute $right,
        public Attribute $level,
        public Attribute $parent,
        public ?Attribute $tree = null,
    ) {
    }

    public function isMulti(): bool
    {
        return $this->tree !== null;
    }

    /**
     * @return Attribute[]
     */
    public function columnsList(): array
    {
        return array_filter(
            [
                $this->left,
                $this->right,
                $this->level,
                $this->parent,
                $this->tree,
            ]
        );
    }

    /**
     * @return string[]
     */
    public function columnsNames(): array
    {
        return array_map(strval(...), $this->columnsList());
    }
}
