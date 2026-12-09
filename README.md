[logo]: https://github.com/jefr26/uFramework/raw/master/uFramework.png "uFramework"
![uFramework][logo]
# uFramework

A minimal, secure PHP 8.5+ MVC framework.

## Requirements

- PHP `>= 8.5`
- Composer `>= 2.x`

## Features

- Minimal MVC architecture (`Core\Application`, `Core\Controller`, `Core\Model`, `Core\View`)
- Environment-based configuration via `.env` ([Symfony Dotenv](https://symfony.com/doc/current/components/dotenv.html) + `Core\Env`)
- Database abstraction with [Doctrine DBAL 4](https://www.doctrine-project.org/projects/dbal.html) and shared connections
- Templates with [Twig 3](https://twig.symfony.com/) (auto-escaping enabled)
- Validation helper powered by [Respect\Validation 3](https://respect-validation.readthedocs.io/)
- Built-in CSRF protection (`Core\Csrf`, `{{ csrf_token() }}`, and `{{ csrf_field() }}` in Twig)
- Explicit HTTP method restrictions via `#[Core\HttpMethod]` attribute
- Secure sessions and fixed-window rate limiting
- Security headers, Host Header validation, and production error handling

## Installation

```bash
composer install
cp .env.example .env
```

Edit `.env` to configure `APP_ENV`, `APP_URL` (or exact `TRUSTED_HOSTS`), database (`DB_*`), and mail (`MAIL_*`) settings. `APP_URL` is recommended because it fixes the public origin and also handles TLS termination at a reverse proxy. Production starts with `APP_ENV=production` when the setting is absent, and requires `APP_URL` or `TRUSTED_HOSTS`.

> **Web Server Note:** Always point your virtual host `DocumentRoot` to the `public/` directory. Never expose the project root, `cache/`, `.env`, or source directories directly. When adding file uploads, store them outside the web root where possible; otherwise disable script execution in the upload directory.

Example Nginx routing (configure TLS certificates and the PHP-FPM socket for your host):

```nginx
server {
    listen 443 ssl;
    server_name example.com;
    root /var/www/uframework/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location ~ \.php(?:/|$) {
        return 404;
    }

    location ~ /\. {
        deny all;
    }
}
```

Controller actions are not routes unless they declare `#[HttpMethod([...])]`; use `GET`/`HEAD` for read-only actions and restrict state changes to `POST` (or the appropriate write verb). The router rejects `POST`, `PUT`, `PATCH`, and `DELETE` requests without a valid CSRF token (`_token` field or `X-CSRF-Token` header) with HTTP 403 before the action runs; mark an action with `#[Core\SkipCsrf]` only when it is authenticated by other means, such as a signed webhook. `Controller::redirect()` validates the destination and status but returns normally, so the caller should `return` or otherwise stop the action after redirecting.

`Core\RateLimiter::allow($key, $limit, $windowSeconds)` stores fixed-window counters in the protected `cache/` directory; use a stable, user-specific key such as a normalized account identifier plus an action name.

### Production checklist

- `APP_ENV=production` and `APP_URL` set to the public HTTPS origin. Without `APP_URL`/`TRUSTED_HOSTS`, non-production environments only answer on `localhost`, `127.0.0.1`, and `[::1]`.
- `.env` readable only by the PHP user (`chmod 600 .env`); one least-privilege database user per connection.
- Remote MySQL connections use TLS (`DB_SSL_CA`); production refuses remote `pdo_mysql` hosts without it unless `DB_SSL_REQUIRED=false`.
- `php.ini`: `expose_php=Off`, `display_errors=Off`, `log_errors=On` with `error_log` outside `public/`, `zend.exception_ignore_args=On`; consider `disable_functions=exec,passthru,shell_exec,system,proc_open,popen`.
- Clear `cache/` on every deploy (Twig does not auto-reload in production).
- Enable HTTPS redirection (see the commented rule in `public/.htaccess`) and keep HSTS `includeSubDomains` only if every subdomain serves HTTPS.
- The CSP nonce is cached per PHP process; long-running runtimes (Swoole, RoadRunner, FrankenPHP worker mode) need a per-request reset.

## API Reference

All framework PHP methods have PHPDoc in their source files. This section summarizes the methods intended for application code; internal routing and storage helpers are private implementation details.

### Routing and controllers

- `new Core\Application(?string $basePath = null, string $controllerNamespace = '\\Application\\Controllers\\')` configures the URL prefix and controller namespace. `start_app(): void` resolves and dispatches the current request; invalid routes use the error controller or a plain 404 response.
- `Core\HttpMethod::__construct(array|string $methods)` is used as `#[HttpMethod([...])]` on every routed action. Methods are normalized to uppercase; invalid or empty values throw `InvalidArgumentException`.
- `Core\Controller::view(string $view, array $data = []): void` renders a Twig template from `Application/Views/`.
- `Core\Controller::json(mixed $data, int $status = 200): void` emits a JSON response and throws `JsonException` if encoding fails.
- `Core\Controller::redirect(string $path, int $status = 302): void` accepts an internal path or an absolute URL under `URL`; it rejects external targets and unsupported status codes. It does not stop action execution, so return or otherwise end the action afterward.
- `Core\Controller::csrfToken(): string` gets or creates the current token. `verifyCsrf(?string $token = null): bool` checks the explicit token first, then `$_POST['_token']`, then `X-CSRF-Token`. The router already performs this check for write methods; call it manually only for custom token sources.
- `#[Core\SkipCsrf]` exempts a routed action from the router's automatic CSRF check.
- `Core\Controller::validate(array $data, array $rules): array` returns a `field => message` map for invalid fields; see `Core\Validator` below.

### Environment and requests

- `Core\Env::load(string $path): void` loads one dotenv file without overriding existing environment values. `boot(string $path, string $defaultEnv = 'production'): void` loads environment-specific dotenv files.
- `Core\Env::get(string $key, ?string $default = null): ?string`, `getInt(string $key, ?int $default = null): ?int`, and `getBool(string $key, bool $default = false): bool` read typed environment values. Invalid integers and unrecognized booleans use their defaults.
- `Core\Request::isHttps(): bool` resolves HTTPS from `APP_URL` first, then server variables. `subFolder(): string` resolves the normalized application path.
- `Core\Request::baseUrl(): string` creates the canonical base URL and validates the incoming host against `APP_URL` and/or `TRUSTED_HOSTS`; it throws `UntrustedHostException` for invalid or untrusted hosts and requires host configuration in production.

### Sessions and CSRF

- `Core\Session::start(): void` starts or reuses the hardened session and refreshes its activity time. Sessions expire after `SESSION_IDLE_TIMEOUT` seconds of inactivity (default 1800) or `SESSION_ABSOLUTE_TIMEOUT` seconds after creation (default 28800). In CLI or after response headers have been sent, it initializes the in-memory session array instead.
- `Core\Session::get(string $key, mixed $default = null): mixed`, `set(string $key, mixed $value): void`, and `remove(string $key): void` access application session values. Empty keys and the `_uframework_` prefix are reserved.
- `Core\Session::regenerate(): void` regenerates an active session identifier and CSRF token. `destroy(): void` clears the session and expires its cookie when possible.
- Call `Core\Session::start()` before reading `$_SESSION` directly; prefer the session accessors for application values. Do not dump session contents or `$_SERVER` into user-facing pages, since they may contain sensitive data.
- `Core\Csrf::token(): string` gets or creates a session token, `regenerate(): string` replaces it, and `verify(?string $submittedToken): bool` compares a candidate in constant time.
- Twig templates also receive `csrf_token()`, `csrf_field()`, and `csp_nonce()`; the field helper returns an escaped hidden input.

### Database and validation

- `new Core\Model(string $database = 'default')` uses `DB_*` settings for the default connection and `DB_<NAME>_*` for named connections. The connection is not public; subclasses use the protected `db(): Doctrine\DBAL\Connection` accessor.
- `Core\Model::setConnection(string $database, Doctrine\DBAL\Connection $connection): void` injects a cached connection, and `clearConnections(): void` clears the shared connection cache.
- `Core\Validator::rule(): Respect\Validation\ValidatorBuilder` creates a rule builder. `validate(array $data, array $rules): array` validates each configured field and returns messages for failures.

### Views, headers, and rate limiting

- `new Core\View(string $view = '', array $data = [])` configures a template and data. `render(?string $view = null, ?array $data = null): void` renders to output, using constructor values when arguments are omitted. Twig has auto-escaping and strict variables enabled.
- `Core\SecurityHeaders::nonce(): string` returns the cached CSP nonce; `contentSecurityPolicy(): string` builds the CSP value. `send(bool $isHttps): void` sends framework headers if possible and includes HSTS only for HTTPS responses.
- `Core\RateLimiter::allow(string $key, int $limit, int $windowSeconds): bool` consumes an allowed attempt in a fixed window; it returns `false` after the limit is reached or if the configured key storage is full. Invalid arguments or storage failures throw an exception.

## Running Locally

```bash
composer serve
```

Then open `http://localhost:8000`.

## Quality & Security Checks

```bash
composer check
```

Individual commands:
- `composer lint` — PHP syntax check
- `composer phpstan` — Static analysis (level 8)
- `composer cs` — PSR-12 coding standard check
- `composer test` — PHPUnit test suite
- `composer audit` — Dependency vulnerability audit

