<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Exceptions;

class ValidationException extends EdgeTrustException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
