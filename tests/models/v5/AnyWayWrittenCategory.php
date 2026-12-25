<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\models\v5;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Writes its row in any of the ways models do, and has a listener ahead of the package's.
 */
class AnyWayWrittenCategory extends MultiCategory
{
    public const string PLAIN = 'by Eloquent';

    public const string COUNTER_FIRST = 'a counter, then by Eloquent';

    public const string COUNTER = 'by a counter';

    public const string OWN = 'by a statement of its own';

    public static string $write = self::PLAIN;

    /** @var (Closure(string, self): mixed)|null */
    public static ?Closure $early = null;

    protected static function booting(): void
    {
        foreach (['saving', 'updating'] as $event) {
            static::$event(static fn(self $node) => static::$early === null ? null : (static::$early)($event, $node));
        }
    }

    protected function performUpdate(Builder $query)
    {
        return match (static::$write) {
            self::PLAIN         => parent::performUpdate($query),
            self::COUNTER_FIRST => $this->increment('version') !== false && parent::performUpdate($query),
            self::COUNTER       => $this->increment('version', 1, $this->getDirty()) !== false,
            self::OWN           => $this->writeRow($query),
        };
    }

    private function writeRow(Builder $query): bool
    {
        if ($this->fireModelEvent('updating') === false) {
            return false;
        }

        if (($dirty = $this->getDirty()) !== []) {
            $this->setKeysForSaveQuery($query)->toBase()->update($dirty);
            $this->syncChanges();
            $this->fireModelEvent('updated', false);
        }

        return true;
    }
}
