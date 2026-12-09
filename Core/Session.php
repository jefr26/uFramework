<?php

declare(strict_types=1);

namespace Core;

/**
 * Manage hardened PHP sessions, application values, and inactivity expiry.
 */
final class Session
{
    private const string LAST_ACTIVITY_KEY = '_uframework_last_activity';

    /**
     * Start a hardened session and refresh its inactivity timestamp.
     *
     * In CLI mode or after headers have been sent, initializes the session array without starting
     * PHP's cookie-backed session. Active sessions are reused.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::expireIfInactive();
            return;
        }

        if (PHP_SAPI === 'cli' || headers_sent()) {
            $_SESSION ??= [];
            self::expireIfInactive();
            return;
        }

        $isHttps = Request::isHttps();
        if ($isHttps) {
            session_name('__Host-uframework');
        }

        session_start([
            'cookie_httponly' => true,
            'cookie_secure' => $isHttps,
            'cookie_samesite' => 'Lax',
            'cookie_path' => '/',
            'cookie_domain' => '',
            'use_only_cookies' => true,
            'use_strict_mode' => true,
            'use_trans_sid' => false,
            'gc_maxlifetime' => self::idleTimeout(),
        ]);

        self::expireIfInactive();
    }

    /**
     * Regenerate the active session identifier and its CSRF token.
     *
     * Starts the session if needed; the identifier is regenerated only when PHP reports an active session.
     */
    public static function regenerate(): void
    {
        self::start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        Csrf::regenerate();
    }

    /**
     * Clear and destroy the active session, expiring its cookie when possible.
     *
     * The in-memory `$_SESSION` array is cleared even when no session is active.
     */
    public static function destroy(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies') === '1' && !headers_sent()) {
                $params = session_get_cookie_params();
                $sessionName = session_name();
                if ($sessionName !== false) {
                    setcookie($sessionName, '', [
                        'expires' => time() - 42000,
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => $params['secure'],
                        'httponly' => $params['httponly'],
                        'samesite' => $params['samesite'],
                    ]);
                }
            }
            session_destroy();
        }

        $_SESSION = [];
    }

    /**
     * Read a value from the session.
     *
     * @param string $key     Application-owned session key.
     * @param mixed  $default Value returned when the key is absent.
     * @return mixed Stored value or the supplied default.
     * @throws \InvalidArgumentException If the key is empty or uses the framework's reserved prefix.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        self::validateKey($key);
        self::start();

        return $_SESSION[$key] ?? $default;
    }

    /**
     * Store a value in the session.
     *
     * @param string $key   Application-owned session key.
     * @param mixed  $value Value to store.
     * @throws \InvalidArgumentException If the key is empty or uses the framework's reserved prefix.
     */
    public static function set(string $key, mixed $value): void
    {
        self::validateKey($key);
        self::start();
        $_SESSION[$key] = $value;
    }

    /**
     * Remove an application-owned value from the session.
     *
     * @param string $key Session key to remove.
     * @throws \InvalidArgumentException If the key is empty or uses the framework's reserved prefix.
     */
    public static function remove(string $key): void
    {
        self::validateKey($key);
        self::start();
        unset($_SESSION[$key]);
    }

    /**
     * Expire an inactive session and record the current activity time.
     */
    private static function expireIfInactive(): void
    {
        $timeout = self::idleTimeout();
        $lastActivity = $_SESSION[self::LAST_ACTIVITY_KEY] ?? null;
        if (is_int($lastActivity) && time() - $lastActivity > $timeout) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        $_SESSION[self::LAST_ACTIVITY_KEY] = time();
    }

    /**
     * Read the configured positive idle timeout, falling back to 1800 seconds.
     */
    private static function idleTimeout(): int
    {
        $timeout = Env::getInt('SESSION_IDLE_TIMEOUT', 1800) ?? 1800;

        return $timeout > 0 ? $timeout : 1800;
    }

    /**
     * Reject empty session keys and keys reserved for framework state.
     *
     * @param string $key Candidate session key.
     * @throws \InvalidArgumentException If the key is empty or starts with `_uframework_`.
     */
    private static function validateKey(string $key): void
    {
        if ($key === '' || str_starts_with($key, '_uframework_')) {
            throw new \InvalidArgumentException('Invalid session key.');
        }
    }
}
