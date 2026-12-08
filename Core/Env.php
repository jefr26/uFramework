<?php

declare(strict_types=1);

namespace Core;

use Symfony\Component\Dotenv\Dotenv;

/**
 * Environment loader (powered by symfony/dotenv) and typed variable accessor.
 */
final class Env
{
    /**
     * Load a specific .env file without overriding existing environment variables.
     */
    public static function load(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        (new Dotenv())->load($path);
    }

    /**
     * Load .env and environment-specific overrides (.env.local, .env.<env>, .env.<env>.local).
     */
    public static function boot(string $path, string $defaultEnv = 'development'): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        (new Dotenv())->loadEnv($path, 'APP_ENV', $defaultEnv, ['testing', 'test']);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV) && is_string($_ENV[$key])) {
            return $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER) && is_string($_SERVER[$key])) {
            return $_SERVER[$key];
        }

        $val = getenv($key);
        if (is_string($val)) {
            return $val;
        }

        return $default;
    }

    public static function getInt(string $key, ?int $default = null): ?int
    {
        $value = self::get($key);
        if ($value === null || $value === '' || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $default;
        }

        return (int) $value;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            return $default;
        }

        return match (strtolower($value)) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }
}
