<?php

declare(strict_types=1);

namespace Exora\Database;

/**
 * A row would repeat a primary or unique key. Still a PDOException, so code
 * that catches that one keeps working.
 */
class UniqueConstraintViolationException extends \PDOException
{
    public static function from(\PDOException $e): ?self
    {
        $driverCode = $e->errorInfo[1] ?? null;
        $duplicate = (string) $e->getCode() === '23505'
            || $driverCode === 1062
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');

        if (!$duplicate) {
            return null;
        }

        $exception = new self($e->getMessage(), 0, $e);
        $exception->code = $e->getCode();
        $exception->errorInfo = $e->errorInfo;

        return $exception;
    }
}
