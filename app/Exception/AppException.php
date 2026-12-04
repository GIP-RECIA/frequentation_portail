<?php

namespace App\Exception;

use Exception;
use Throwable;

/**
 * Base commune des exceptions applicatives, pour éviter de dupliquer
 * le même constructeur dans chaque sous-classe
 */
abstract class AppException extends Exception {
    public function __construct(string $message, int $code = 0, ?Throwable $previous = null) {
        parent::__construct($message, $code, $previous);
    }
}
