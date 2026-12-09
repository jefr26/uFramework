<?php

declare(strict_types=1);

namespace Core;

/**
 * Resolve trusted request URL details and deployment base paths.
 */
final class Request
{
    /**
     * Determine whether the public request URL uses HTTPS.
     *
     * A valid scheme in `APP_URL` takes precedence; otherwise the request HTTPS flag and port are used.
     */
    public static function isHttps(): bool
    {
        $appUrl = Env::get('APP_URL');
        if ($appUrl !== null && $appUrl !== '') {
            $scheme = parse_url($appUrl, PHP_URL_SCHEME);
            if (is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true)) {
                return strtolower($scheme) === 'https';
            }
        }

        return (
            is_string($_SERVER['HTTPS'] ?? null)
            && $_SERVER['HTTPS'] !== ''
            && strtolower($_SERVER['HTTPS']) !== 'off'
        )
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /**
     * Determine the application's normalized subfolder path.
     *
     * Uses the path configured in `APP_URL` when present; otherwise derives it from `SCRIPT_NAME`
     * and removes a terminal `/public` directory.
     */
    public static function subFolder(): string
    {
        $appUrl = Env::get('APP_URL');
        if ($appUrl !== null && $appUrl !== '') {
            $path = parse_url($appUrl, PHP_URL_PATH);

            return self::normalizePath(is_string($path) ? $path : '/');
        }

        $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $directory = dirname($scriptPath);
        if ($directory === '.' || $directory === '/') {
            return '/';
        }

        if (str_ends_with($directory, '/public')) {
            $directory = substr($directory, 0, -strlen('/public'));
        }

        return self::normalizePath($directory);
    }

    /**
     * Build the canonical base URL and enforce the configured host allowlist.
     *
     * `APP_URL` supplies the scheme, host, and path. Otherwise the request host is checked against
     * `TRUSTED_HOSTS` when configured; production requires one of those configuration options, and
     * non-production environments without them accept only loopback hosts (`localhost`, `127.0.0.1`,
     * `[::1]`, with any port). Production is determined by `Env::isProduction()`.
     *
     * @return string Absolute base URL ending in `/`, for example `https://example.com/app/`.
     * @throws UntrustedHostException If the request host is invalid, not in the allowlist, or not a
     *                                loopback host when no host configuration exists.
     * @throws \RuntimeException If production has no canonical host configuration or configuration is invalid.
     */
    public static function baseUrl(): string
    {
        $appUrl = Env::get('APP_URL');
        $trustedHosts = self::trustedHosts();
        $hasHostConfiguration = ($appUrl !== null && trim($appUrl) !== '') || $trustedHosts !== [];

        if (!$hasHostConfiguration && Env::isProduction()) {
            throw new \RuntimeException('Production requires APP_URL or TRUSTED_HOSTS.');
        }

        $configured = $appUrl !== null && trim($appUrl) !== '' ? self::parseAppUrl($appUrl) : null;
        $requestHostValue = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? null;
        $requestHost = is_string($requestHostValue) && $requestHostValue !== ''
            ? self::normalizeHost($requestHostValue)
            : null;

        if ($requestHostValue !== null && $requestHost === null) {
            throw new UntrustedHostException('Invalid request host.');
        }

        if ($configured !== null || $trustedHosts !== []) {
            $allowedHosts = $trustedHosts;
            if ($configured !== null) {
                $allowedHosts[] = $configured['host'];
            }
            $allowedHosts = array_values(array_unique($allowedHosts));

            if ($requestHost === null || !in_array($requestHost, $allowedHosts, true)) {
                throw new UntrustedHostException('Request host is not trusted.');
            }
        } elseif ($requestHost !== null && !self::isLoopbackHost($requestHost)) {
            // Without host configuration, non-production environments only serve loopback hosts so a
            // forgotten APP_ENV=development/test on a public server cannot trust arbitrary Host headers.
            throw new UntrustedHostException('Request host is not trusted without APP_URL or TRUSTED_HOSTS.');
        }

        $host = $configured['host'] ?? $requestHost ?? 'localhost';
        $scheme = $configured['scheme'] ?? (self::isHttps() ? 'https' : 'http');
        $path = $configured['path'] ?? self::subFolder();

        return $scheme . '://' . $host . $path;
    }

    /**
     * Parse and validate a configured public base URL.
     *
     * @param string $appUrl Absolute HTTP or HTTPS URL from the environment.
     * @return array{scheme: string, host: string, path: string}
     * @throws \RuntimeException If the scheme, host, port, or path is invalid.
     */
    private static function parseAppUrl(string $appUrl): array
    {
        $parts = parse_url($appUrl);
        if (
            !is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \RuntimeException(
                'APP_URL must be an absolute HTTP or HTTPS URL without credentials, query, or fragment.'
            );
        }

        $host = strtolower((string) $parts['host']);
        if (isset($parts['port'])) {
            $port = (int) $parts['port'];
            if ($port < 1) {
                throw new \RuntimeException('APP_URL contains an invalid port.');
            }
            $host .= ':' . $port;
        }
        $host = self::normalizeHost($host) ?? throw new \RuntimeException('APP_URL contains an invalid host.');

        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '/';
        if (
            preg_match('#^/[a-zA-Z0-9._~/-]*$#', $path) !== 1
            || str_contains($path, '..')
            || str_contains($path, '//')
        ) {
            throw new \RuntimeException('APP_URL contains an invalid path.');
        }

        return [
            'scheme' => strtolower((string) $parts['scheme']),
            'host' => $host,
            'path' => self::normalizePath($path),
        ];
    }

    /**
     * Validate and canonicalize a hostname or IP address, optionally including a port.
     *
     * @param string $host Candidate host value.
     * @return string|null Lowercase host with normalized port, or `null` when invalid.
     */
    private static function normalizeHost(string $host): ?string
    {
        if (
            trim($host) !== $host
            || preg_match('/^(?:\[[a-fA-F0-9:.]+\]|[a-zA-Z0-9.-]+)(?::[0-9]{1,5})?$/', $host) !== 1
        ) {
            return null;
        }

        $parts = parse_url('http://' . $host);
        if (!is_array($parts) || !isset($parts['host']) || isset($parts['path']) || isset($parts['user'])) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] < 1) {
            return null;
        }

        $normalized = strtolower((string) $parts['host']);
        if (str_starts_with($normalized, '[')) {
            if (filter_var(trim($normalized, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return null;
            }
        } elseif (
            filter_var($normalized, FILTER_VALIDATE_IP) === false
            && $normalized !== 'localhost'
            && filter_var($normalized, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
        ) {
            return null;
        }

        return $normalized . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    /**
     * Determine whether a normalized host (with optional port) refers to the local machine.
     *
     * The port is ignored. Only the exact names `localhost`, `127.0.0.1`, and `[::1]` match; other
     * addresses in `127.0.0.0/8` are not treated as loopback.
     *
     * @param string $host Normalized lowercase host returned by `normalizeHost()`.
     * @return bool Whether the hostname part is a recognized loopback name.
     */
    private static function isLoopbackHost(string $host): bool
    {
        $hostname = str_starts_with($host, '[')
            ? substr($host, 0, (int) strpos($host, ']') + 1)
            : explode(':', $host, 2)[0];

        return in_array($hostname, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * Parse the comma-separated trusted host allowlist from the environment.
     *
     * @return list<string>
     * @throws \RuntimeException If any configured host is invalid.
     */
    private static function trustedHosts(): array
    {
        $value = Env::get('TRUSTED_HOSTS');
        if ($value === null || trim($value) === '') {
            return [];
        }

        $hosts = [];
        foreach (explode(',', $value) as $host) {
            $normalized = self::normalizeHost(trim($host));
            if ($normalized === null) {
                throw new \RuntimeException('TRUSTED_HOSTS contains an invalid host.');
            }
            $hosts[] = $normalized;
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Normalize a URL path to `/` or a path with leading and trailing slashes.
     *
     * @param string $path Candidate URL path.
     */
    private static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : $path . '/';
    }
}
