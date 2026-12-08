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
     */
    protected function view(string $view, array $data = []): void
    {
        $v = new View($view, $data);
        $v->render();
    }

    /**
     * Send a JSON response.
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
     */
    protected function redirect(string $path, int $status = 302): void
    {
        if (str_contains($path, "\r") || str_contains($path, "\n") || str_contains($path, "\0")) {
            throw new \InvalidArgumentException('Invalid redirect target.');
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
     * Return the active CSRF token.
     */
    protected function csrfToken(): string
    {
        return Csrf::token();
    }

    /**
     * Verify a CSRF token from POST body or X-CSRF-Token header.
     */
    protected function verifyCsrf(?string $token = null): bool
    {
        $candidate = $token
            ?? (is_string($_POST['_token'] ?? null) ? $_POST['_token'] : null)
            ?? (is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : null);

        return Csrf::verify($candidate);
    }

    /**
     * Validate input data against Respect\Validation rules.
     *
     * @param array<string, mixed>                  $data
     * @param array<string, ValidatorBuilder|Chain> $rules
     * @return array<string, string>
     */
    protected function validate(array $data, array $rules): array
    {
        return Validator::validate($data, $rules);
    }
}
