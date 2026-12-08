<?php

declare(strict_types=1);

namespace Core;

/**
 * CSRF token generation and verification helper.
 */
final class Csrf
{
    private const string SESSION_KEY = '_uframework_csrf_token';

    /**
     * Get the current CSRF token, generating one if needed.
     */
    public static function token(): string
    {
        self::ensureSession();

        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    /**
     * Regenerate the CSRF token (e.g. after login or sensitive form submission).
     */
    public static function regenerate(): string
    {
        self::ensureSession();
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;

        return $token;
    }

    /**
     * Verify a submitted CSRF token in constant time.
     */
    public static function verify(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        self::ensureSession();
        $storedToken = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($storedToken) || $storedToken === '') {
            return false;
        }

        return hash_equals($storedToken, $submittedToken);
    }

    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_SAPI === 'cli' || headers_sent()) {
            $_SESSION ??= [];

            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443);

        session_start([
            'cookie_httponly' => true,
            'cookie_secure' => $isHttps,
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
        ]);
    }
}
