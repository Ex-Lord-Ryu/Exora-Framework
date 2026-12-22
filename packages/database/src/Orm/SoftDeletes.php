<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

/**
 * Adds soft delete support (deleted_at timestamp) to a Model.
 */
trait SoftDeletes
{
    public static function withTrashed(): ModelQuery
    {
        return static::query()->withTrashed();
    }

    public static function onlyTrashed(): ModelQuery
    {
        return static::query()->onlyTrashed();
    }

    public function trashed(): bool
    {
        return $this->getAttribute($this->getDeletedAtColumn()) !== null;
    }

    public function restore(): bool
    {
        $this->setAttribute($this->getDeletedAtColumn(), null);

        return $this->save();
    }
}
