<?php

declare(strict_types=1);

namespace Core;

/**
 * Manage hardened PHP sessions, application values, and inactivity expiry.
 */
final class Session
{
    private const string LAST_ACTIVITY_KEY = '_uframework_last_activity';

    private const string CREATED_AT_KEY = '_uframework_created_at';

    /**
     * Start a hardened session and refresh its inactivity timestamp.
     *
     * Sessions idle longer than `SESSION_IDLE_TIMEOUT` or older than `SESSION_ABSOLUTE_TIMEOUT` are
     * cleared and, when active, receive a new identifier before the request continues.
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
     * Expire a session that is inactive or older than its absolute lifetime, then record activity.
     *
     * Expired sessions are cleared, including the CSRF token, and receive a new identifier when a
     * PHP session is active. The creation time is set when absent or invalid (for example, after
     * expiry or for sessions created before the absolute timeout existed), and the last-activity
     * time is always set to the current time.
     */
    private static function expireIfInactive(): void
    {
        $now = time();
        $lastActivity = $_SESSION[self::LAST_ACTIVITY_KEY] ?? null;
        $createdAt = $_SESSION[self::CREATED_AT_KEY] ?? null;
        $isIdle = is_int($lastActivity) && $now - $lastActivity > self::idleTimeout();
        $isTooOld = is_int($createdAt) && $now - $createdAt > self::absoluteTimeout();

        if ($isIdle || $isTooOld) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        if (!is_int($_SESSION[self::CREATED_AT_KEY] ?? null)) {
            $_SESSION[self::CREATED_AT_KEY] = $now;
        }
        $_SESSION[self::LAST_ACTIVITY_KEY] = $now;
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
     * Read the configured positive absolute session lifetime, falling back to 28800 seconds (8 hours).
     *
     * The value comes from `SESSION_ABSOLUTE_TIMEOUT`; missing, non-integer, zero, or negative values
     * use the default.
     *
     * @return int Maximum session age in seconds.
     */
    private static function absoluteTimeout(): int
    {
        $timeout = Env::getInt('SESSION_ABSOLUTE_TIMEOUT', 28800) ?? 28800;

        return $timeout > 0 ? $timeout : 28800;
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
