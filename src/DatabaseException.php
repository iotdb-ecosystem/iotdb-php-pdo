<?php

declare(strict_types=1);

namespace IoTDB\PdoStyle;

use RuntimeException;

final class DatabaseException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $serverCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $serverCode ?? 0, $previous);
    }
}
