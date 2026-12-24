<?php

declare(strict_types=1);

namespace Fureev\Trees\Config;

use Fureev\Trees\Exceptions\Exception;

enum FieldType: string
{
    case UnsignedSmallInteger  = 'unsignedSmallInteger';
    case UnsignedMediumInteger = 'unsignedMediumInteger';
    case UnsignedBigInteger    = 'unsignedBigInteger';
    case UnsignedInteger       = 'unsignedInteger';

    case UUID = 'uuid';
    case ULID = 'ulid';

    public function isInteger(): bool
    {
        return match ($this) {
            self::UUID, self::ULID => false,
            default                => true,
        };
    }

    public static function fromString(string $value): self
    {
        return match ($value) {
            'int'            => self::UnsignedInteger,
            'uuid', 'string' => self::UUID,
            'ulid'           => self::ULID,
            default          => throw new Exception("Invalid type: $value"),
        };
    }

    public function toModelCast(): string
    {
        return $this->isInteger() ? 'integer' : 'string';
    }
}
