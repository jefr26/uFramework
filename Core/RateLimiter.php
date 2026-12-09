<?php

declare(strict_types=1);

namespace Core;

/**
 * Persistent fixed-window request limiter backed by a locked file in the project cache directory.
 */
final class RateLimiter
{
    private const int MAX_KEYS = 10000;

    private const int MAX_STATE_BYTES = 4194304;

    /**
     * Consume one attempt for a key if its fixed-window limit has not been reached.
     *
     * Allowed attempts increment the counter; denied attempts do not. Keys are hashed before
     * storage, and the shared state is protected with an exclusive file lock.
     *
     * @param string $key           Stable identifier for the limited resource or caller.
     * @param int    $limit         Maximum allowed attempts in the window.
     * @param int    $windowSeconds Window duration in seconds.
     * @return bool Whether the current attempt is allowed.
     * @throws \InvalidArgumentException If the key, limit, or window is invalid.
     * @throws \RuntimeException If secure storage cannot be created, read, locked, or updated.
     * @throws \JsonException If the persisted state cannot be decoded or encoded.
     */
    public static function allow(string $key, int $limit, int $windowSeconds): bool
    {
        if ($key === '' || strlen($key) > 512 || $limit < 1 || $windowSeconds < 1) {
            throw new \InvalidArgumentException('A non-empty key and positive limit/window are required.');
        }
        if (!defined('ROOT')) {
            throw new \RuntimeException('The project root is not configured.');
        }

        $cacheDir = ROOT . 'cache';
        if (!is_dir($cacheDir) && !mkdir($cacheDir, 0755, true) && !is_dir($cacheDir)) {
            throw new \RuntimeException('Failed to create cache directory.');
        }
        if (is_link($cacheDir) || !chmod($cacheDir, 0755)) {
            throw new \RuntimeException('Cache directory must be a non-symlink directory with secure permissions.');
        }

        $rateLimitDir = $cacheDir . DIRECTORY_SEPARATOR . 'rate-limits';
        if (!is_dir($rateLimitDir) && !mkdir($rateLimitDir, 0700, true) && !is_dir($rateLimitDir)) {
            throw new \RuntimeException('Failed to create rate-limit storage directory.');
        }
        if (is_link($rateLimitDir)) {
            throw new \RuntimeException('Rate-limit storage directory must not be a symbolic link.');
        }
        if (!chmod($rateLimitDir, 0700)) {
            throw new \RuntimeException('Failed to secure rate-limit storage directory.');
        }

        $path = $rateLimitDir . DIRECTORY_SEPARATOR . 'state.json';
        if (is_link($path)) {
            throw new \RuntimeException('Rate-limit storage file must not be a symbolic link.');
        }

        $file = fopen($path, 'c+');
        if ($file === false) {
            throw new \RuntimeException('Failed to open rate-limit storage.');
        }

        try {
            if (!flock($file, LOCK_EX)) {
                throw new \RuntimeException('Failed to lock rate-limit storage.');
            }
            if (!chmod($path, 0600)) {
                throw new \RuntimeException('Failed to secure rate-limit storage.');
            }

            $now = time();
            rewind($file);
            $content = stream_get_contents($file, self::MAX_STATE_BYTES + 1);
            if (!is_string($content) || strlen($content) > self::MAX_STATE_BYTES) {
                throw new \RuntimeException('Rate-limit storage is invalid or too large.');
            }
            $decoded = $content === '' ? [] : json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \RuntimeException('Rate-limit storage is invalid.');
            }

            /** @var array<string, array{started_at: int, count: int, window_seconds: int}> $state */
            $state = [];
            foreach ($decoded as $stateKey => $entry) {
                if (
                    !is_string($stateKey)
                    || preg_match('/^[a-f0-9]{64}$/', $stateKey) !== 1
                    || !is_array($entry)
                    || !is_int($entry['started_at'] ?? null)
                    || !is_int($entry['count'] ?? null)
                    || !is_int($entry['window_seconds'] ?? null)
                    || $entry['started_at'] < 1
                    || $entry['count'] < 0
                    || $entry['window_seconds'] < 1
                ) {
                    throw new \RuntimeException('Rate-limit storage is invalid.');
                }

                if ($now >= $entry['started_at'] && $now - $entry['started_at'] < $entry['window_seconds']) {
                    $state[$stateKey] = [
                        'started_at' => $entry['started_at'],
                        'count' => $entry['count'],
                        'window_seconds' => $entry['window_seconds'],
                    ];
                }
            }

            $keyHash = hash('sha256', $key);
            $isNewKey = !isset($state[$keyHash]);
            if ($isNewKey && count($state) >= self::MAX_KEYS) {
                self::writeState($file, $state);
                return false;
            }

            $entry = $state[$keyHash] ?? [
                'started_at' => $now,
                'count' => 0,
                'window_seconds' => $windowSeconds,
            ];
            if (
                $entry['window_seconds'] !== $windowSeconds
                || $now < $entry['started_at']
                || $now - $entry['started_at'] >= $windowSeconds
            ) {
                $entry = [
                    'started_at' => $now,
                    'count' => 0,
                    'window_seconds' => $windowSeconds,
                ];
            }

            $allowed = $entry['count'] < $limit;
            if ($allowed) {
                $entry['count']++;
            }
            $state[$keyHash] = $entry;
            self::writeState($file, $state);

            return $allowed;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /**
     * Replace the locked storage contents with the supplied limiter state.
     *
     * @param resource $file
     * @param array<string, array{started_at: int, count: int, window_seconds: int}> $state
     * @throws \JsonException If the state cannot be encoded as JSON.
     * @throws \RuntimeException If the file cannot be truncated, written, or flushed.
     */
    private static function writeState($file, array $state): void
    {
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($file);
        if (!ftruncate($file, 0)) {
            throw new \RuntimeException('Failed to update rate-limit storage.');
        }

        $offset = 0;
        $length = strlen($encoded);
        while ($offset < $length) {
            $written = fwrite($file, substr($encoded, $offset));
            if ($written === false || $written === 0) {
                throw new \RuntimeException('Failed to update rate-limit storage.');
            }
            $offset += $written;
        }

        if (!fflush($file)) {
            throw new \RuntimeException('Failed to update rate-limit storage.');
        }
    }
}
