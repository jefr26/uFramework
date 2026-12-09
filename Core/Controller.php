<?php

declare(strict_types=1);

namespace Core;

use Respect\Validation\Mixins\Chain;
use Respect\Validation\ValidatorBuilder;

/**
 * Base controller providing view rendering, JSON responses, redirects, CSRF, and validation helpers.
 */
abstract class Controller
{
    /**
     * Render a Twig view template.
     *
     * @param array<string, mixed> $data
     * @throws \InvalidArgumentException If the view name is empty or contains an unsafe path.
     * @throws \RuntimeException If the template cannot be loaded or rendered.
     */
    protected function view(string $view, array $data = []): void
    {
        $v = new View($view, $data);
        $v->render();
    }

    /**
     * Encode and send a JSON response with the requested HTTP status.
     *
     * The response body is still emitted when headers have already been sent, but the status
     * and content type are set only while headers remain available.
     *
     * @param mixed $data   Value to encode as JSON.
     * @param int   $status HTTP response status code.
     * @throws \JsonException If the value cannot be encoded as JSON.
     */
    protected function json(mixed $data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * Perform a safe internal redirect (prevents open redirects and header injection).
     * The caller remains responsible for ending the action after this method returns.
     *
     * @param string $path   Internal path or an absolute URL beginning with the configured `URL`.
     * @param int    $status Redirect status; must be one of 301, 302, 303, 307, or 308.
     * @throws \InvalidArgumentException If the target contains controls/backslashes, is external,
     *                                    or the status is unsupported.
     */
    protected function redirect(string $path, int $status = 302): void
    {
        if (preg_match('/[\\x00-\\x1F\\x7F\\\\]/', $path) === 1) {
            throw new \InvalidArgumentException('Invalid redirect target.');
        }

        if (!in_array($status, [301, 302, 303, 307, 308], true)) {
            throw new \InvalidArgumentException('Invalid redirect status code.');
        }

        if (preg_match('#^https?://#i', $path) === 1 || str_starts_with($path, '//')) {
            if (!defined('URL') || !str_starts_with($path, URL)) {
                throw new \InvalidArgumentException('External redirects are not allowed.');
            }
            $target = $path;
        } else {
            $base = defined('URL') ? URL : '/';
            $target = $base . ltrim($path, '/');
        }

        if (!headers_sent()) {
            header('Location: ' . $target, true, $status);
        }
    }

    /**
     * Return the active CSRF token, creating one and starting the session when necessary.
     *
     * @return string A cryptographically random token encoded as hexadecimal.
     */
    protected function csrfToken(): string
    {
        return Csrf::token();
    }

    /**
     * Verify an explicit token or one supplied in the POST body or `X-CSRF-Token` header.
     *
     * The router already performs this check for POST, PUT, PATCH, and DELETE requests unless the
     * action declares `#[SkipCsrf]`; call it manually only to verify a token from another source.
     * Request values are read through `Csrf::fromRequest()`.
     *
     * @param string|null $token Optional token that takes precedence over request values.
     * @return bool Whether the candidate matches the active session token.
     */
    protected function verifyCsrf(?string $token = null): bool
    {
        return Csrf::verify($token ?? Csrf::fromRequest());
    }

    /**
     * Validate input data against Respect\Validation rules.
     *
     * @param array<string, mixed>                  $data
     * @param array<string, ValidatorBuilder|Chain> $rules
     * @return array<string, string> Map of invalid field names to validation messages.
     */
    protected function validate(array $data, array $rules): array
    {
        return Validator::validate($data, $rules);
    }
}
