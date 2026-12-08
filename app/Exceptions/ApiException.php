<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Business-rule failure returned as a readable message plus a stable `error_code` the apps switch on
 * (rendered by the API exception handler in bootstrap/app.php).
 */
class ApiException extends RuntimeException
{
    /** Message shown to the user, HTTP status, error code, field errors and extra data for the JSON error (400 by default). */
    public function __construct(
        string $message,
        public readonly int $status = 400,
        public readonly ?string $errorCode = null,
        public readonly array $errors = [],
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }
}
