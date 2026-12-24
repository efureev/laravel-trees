<?php

declare(strict_types=1);

namespace Fureev\Trees\Generators;

use Fureev\Trees\Config\Attribute;
use Fureev\Trees\Config\FieldType;
use Fureev\Trees\Config\Helper;
use Fureev\Trees\Exceptions\Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Symfony\Component\Uid\Uuid;

final readonly class TreeIdGenerator implements GeneratorTreeIdContract
{
    public function __construct(private Attribute $attribute)
    {
    }

    /**
     * Generates a new ID for the tree node based on the configured attribute type.
     *
     * @param Model $model The model to generate an ID for
     * @return string|int The generated ID (integer for numeric types, string for UUID)
     * @throws Exception When the ID type is not supported
     */
    #[\Override]
    public function generateId(Model $model): string|int
    {
        $fieldType = $this->attribute->type();

        return match (true) {
            $fieldType->isInteger() => $this->generateMaxId($model),
            $fieldType === FieldType::UUID => $this->generateUuid(),
            $fieldType === FieldType::ULID => $this->generateUlid(),
            default => throw new Exception('Unsupported field type for tree ID generation'),
        };
    }

    /**
     * Generates a sequential integer ID by finding the maximum existing ID and incrementing it.
     *
     * @param Model $model The model to generate an ID for
     * @return int The new maximum ID
     */
    private function generateMaxId(Model $model): int
    {
        // A trashed tree still holds its id: handing it out again puts two trees in one.
        $query = Helper::isModelSoftDeletable($model)
            ? $model->newQuery()->withoutGlobalScope(SoftDeletingScope::class)
            : $model->newQuery();

        return ((int)$query->max((string)$this->attribute) + 1);
    }

    /**
     * Generates a new UUID v7 for use as a tree identifier.
     *
     * @return string The generated UUID as a string
     */
    private function generateUuid(): string
    {
        return (string)Uuid::v7();
    }

    /**
     * Generates a new ULID for use as a tree identifier.
     *
     * @return string The generated ULID as a string
     */
    private function generateUlid(): string
    {
        return Str::ulid() |> strval(...) |> strtolower(...);
    }
}
