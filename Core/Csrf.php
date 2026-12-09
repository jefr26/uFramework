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
     * Return the session's CSRF token, generating and storing one when absent.
     *
     * Starts the session if it has not already been started.
     *
     * @return string Hexadecimal encoding of 32 random bytes.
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
     * Replace the session's CSRF token with a newly generated token.
     *
     * @return string The new token encoded as hexadecimal.
     */
    public static function regenerate(): string
    {
        self::ensureSession();
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;

        return $token;
    }

    /**
     * Compare a submitted token with the session token using a constant-time comparison.
     *
     * @param string|null $submittedToken Candidate token from the request.
     * @return bool Whether a non-empty candidate matches the stored token.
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

    /**
     * Read the submitted CSRF token from the current request.
     *
     * The `_token` POST field takes precedence over the `X-CSRF-Token` header. Non-string values
     * (for example, `_token[]` arrays) are ignored. The value is returned unverified; pass it to
     * `verify()` to compare it with the session token.
     *
     * @return string|null The first string candidate found, or `null` when none is present.
     */
    public static function fromRequest(): ?string
    {
        $postToken = $_POST['_token'] ?? null;
        if (is_string($postToken)) {
            return $postToken;
        }

        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        return is_string($headerToken) ? $headerToken : null;
    }

    /**
     * Ensure the session helper has initialized the request session.
     */
    private static function ensureSession(): void
    {
        Session::start();
    }
}
