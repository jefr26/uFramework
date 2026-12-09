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
     * Load a specific dotenv file without overriding existing environment variables.
     *
     * Missing or unreadable files are ignored.
     *
     * @param string $path Absolute or relative path to the dotenv file.
     */
    public static function load(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        (new Dotenv())->load($path);
    }

    /**
     * Load dotenv configuration and environment-specific override files.
     *
     * Symfony Dotenv also skips loading when the base file is missing or unreadable.
     *
     * @param string $path       Path to the base dotenv file.
     * @param string $defaultEnv Environment name used when `APP_ENV` is not set.
     */
    public static function boot(string $path, string $defaultEnv = 'production'): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        (new Dotenv())->loadEnv($path, 'APP_ENV', $defaultEnv, ['testing', 'test']);
    }

    /**
     * Read a string environment value from `$_ENV`, `$_SERVER`, or the process environment.
     *
     * The first available string value is returned; otherwise the supplied default is used.
     *
     * @param string      $key     Environment variable name.
     * @param string|null $default Value returned when the variable is unavailable or not a string.
     * @return string|null Resolved value, or `null` when neither a value nor default exists.
     */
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

    /**
     * Determine whether the application runs with production rules.
     *
     * Only `development`, `dev`, `testing`, and `test` are treated as non-production; a missing or
     * unknown `APP_ENV` is treated as production so misconfiguration fails closed. The comparison is
     * case-sensitive and reads the current value on every call.
     *
     * @return bool `true` unless `APP_ENV` is exactly one of the non-production names.
     */
    public static function isProduction(): bool
    {
        $environment = self::get('APP_ENV');
        if ($environment === null || $environment === '') {
            return true;
        }

        return !in_array($environment, ['development', 'dev', 'testing', 'test'], true);
    }

    /**
     * Read an environment value as an integer, using the default for invalid or missing values.
     *
     * @param string   $key     Environment variable name.
     * @param int|null $default Value returned when the variable is not a valid integer.
     * @return int|null Parsed integer or the supplied default.
     */
    public static function getInt(string $key, ?int $default = null): ?int
    {
        $value = self::get($key);
        if ($value === null || $value === '' || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $default;
        }

        return (int) $value;
    }

    /**
     * Read an environment value as a boolean using common textual representations.
     *
     * Accepted true values are `1`, `true`, `yes`, and `on`; accepted false values are
     * `0`, `false`, `no`, and `off`, case-insensitively. Unknown values use the default.
     *
     * @param string $key     Environment variable name.
     * @param bool   $default Value returned for missing or unrecognized values.
     */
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
