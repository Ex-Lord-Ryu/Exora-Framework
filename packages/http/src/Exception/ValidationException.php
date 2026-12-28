<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

class ValidationException extends HttpException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(string $message = 'The given data was invalid.', protected array $errors = [])
    {
        parent::__construct(422, $message);
    }

    /**
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * The same, by the name Laravel uses.
     *
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
