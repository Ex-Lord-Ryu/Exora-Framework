<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

use RuntimeException;
use Throwable;

class HttpException extends RuntimeException
{
    /** @var array<string, string|list<string>> */
    protected array $headers = [];

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        protected int $statusCode,
        string $message = '',
        ?Throwable $previous = null,
        array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : (self::reasonPhrase($statusCode)), $statusCode, $previous);
        $this->headers = $headers;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public static function reasonPhrase(int $status): string
    {
        return \Exora\Http\Response::PHRASES[$status] ?? 'Error';
    }
}
