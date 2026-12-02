<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Support;

use RuntimeException;

/**
 * WebDriver が返したエラー（W3C のエラーコード付き。例：no such element / no such alert）。
 */
final class WebDriverError extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct("WebDriver エラー [{$errorCode}] {$message}");
    }
}
