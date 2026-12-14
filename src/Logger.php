<?php

declare(strict_types=1);

namespace App;

/** Tiny console logger so all CLI output goes through one place. */
final class Logger
{
    public static function section(string $message): void
    {
        echo "\n=== {$message} ===\n";
    }

    public static function info(string $message): void
    {
        echo "[INFO] {$message}\n";
    }

    public static function warn(string $message): void
    {
        echo "[WARN] {$message}\n";
    }

    public static function error(string $message): void
    {
        echo "[ERROR] {$message}\n";
    }
}
