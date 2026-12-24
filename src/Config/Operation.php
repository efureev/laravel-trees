<?php

declare(strict_types=1);

namespace Fureev\Trees\Config;

enum Operation
{
    case MakeRoot;
    case PrependTo;
    case AppendTo;
    case InsertBefore;
    case InsertAfter;
    case DeleteAll;
    case RestoreSelfOnly;

    /**
     * Does the operation place a node against another one?
     */
    public function isRelative(): bool
    {
        return $this === self::PrependTo || $this === self::AppendTo || $this->isBeside();
    }

    /**
     * Does it make the two siblings, rather than parent and child?
     */
    public function isBeside(): bool
    {
        return $this === self::InsertBefore || $this === self::InsertAfter;
    }
}
