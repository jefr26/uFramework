<?php

declare(strict_types=1);

namespace Core;

/**
 * Generate and send the framework's HTTP security headers.
 */
final class SecurityHeaders
{
    /**
     * `Permissions-Policy` header value sent with every response.
     *
     * Each listed browser feature is disabled for this origin and all embedded frames.
     */
    public const string PERMISSIONS_POLICY = 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), '
        . 'magnetometer=(), microphone=(), payment=(), usb=()';

    private static ?string $nonce = null;

    /**
     * Return the cached CSP nonce, generating it on first use.
     *
     * The nonce is generated from 18 random bytes and encoded using base64url characters. In
     * request-based PHP runtimes, the cached value is shared by the response header and templates.
     */
    public static function nonce(): string
    {
        return self::$nonce ??= rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }

    /**
     * Build the Content Security Policy header value, including the current style nonce.
     *
     * Scripts and other resources are limited to the same origin, inline styles require the nonce,
     * and `frame-ancestors 'none'` prevents any site, including this one, from framing the page.
     *
     * @return string Semicolon-separated CSP directives.
     */
    public static function contentSecurityPolicy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "script-src 'self'",
            "style-src 'self' 'nonce-" . self::nonce() . "'",
            "img-src 'self' data:",
        ]);
    }

    /**
     * Send the framework's security headers when response headers are still available.
     *
     * Removes `X-Powered-By` and sends `X-Content-Type-Options`, `X-Frame-Options: DENY`,
     * `Referrer-Policy`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`,
     * `Content-Security-Policy`, and `Permissions-Policy` (see `PERMISSIONS_POLICY`).
     * HSTS is sent only when `$isHttps` is true; this method does nothing in CLI mode.
     *
     * @param bool $isHttps Whether the canonical request is HTTPS.
     */
    public static function send(bool $isHttps): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Content-Security-Policy: ' . self::contentSecurityPolicy());
        header('Permissions-Policy: ' . self::PERMISSIONS_POLICY);
        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
