# AGENTS.md

Guidance for AI coding agents working in **uFramework**.

## Project Overview

**uFramework** is a minimal, secure PHP 8.5+ MVC framework (`jefr26/uframework`, license `MPL-2.0`).

- **PHP**: `^8.5` (strict types required in every PHP file)
- **Database**: `doctrine/dbal` `^4.6`
- **Templates**: `twig/twig` `^3.31`
- **Validation**: `respect/validation` `^3.1`
- **Environment**: `symfony/dotenv` `^8.2`
- **Dev Tooling**: `phpunit/phpunit` `^13.5`, `phpstan/phpstan` `^2.4` (level 8), `squizlabs/php_codesniffer` `^4.0` (PSR-12)

## Directory Layout & Namespaces

PSR-4 autoloading in `composer.json`:

- `Core/` → `Core\`
  - `Application.php`: Front-controller URL router and action dispatcher (`start_app()`).
  - `Controller.php`: Abstract base controller (`view()`, `json()`, `redirect()`, `csrfToken()`, `verifyCsrf()`, `validate()`).
  - `Model.php`: Doctrine DBAL 4 connection loader & connection cache (`DB_*` / `DB_<NAME>_*`), with MySQL TLS settings.
  - `View.php`: Twig 3 renderer (`Application/Views/*.twig`, `cache/`, CSRF and CSP Twig functions).
  - `Env.php`: `symfony/dotenv` wrapper (`load()`, `boot()`, `get()`, `getInt()`, `getBool()`).
  - `Csrf.php`: Constant-time CSRF token management (`token()`, `regenerate()`, `verify()`).
  - `Session.php`: hardened cookie-backed session helpers and inactivity timeout.
  - `Request.php`: trusted host, HTTPS, canonical URL, and base-subfolder handling.
  - `SecurityHeaders.php`: security response headers and CSP nonce generation.
  - `RateLimiter.php`: fixed-window request throttling.
  - `Validator.php`: `Respect\Validation` 3 wrapper (`rule()`, `validate()`).
  - `HttpMethod.php`: PHP 8 attribute `#[HttpMethod([...])]`; every routed action must declare it.
  - `SkipCsrf.php`: PHP 8 attribute `#[SkipCsrf]`; exempts an action from the router's automatic CSRF check.
- `Application/` → `Application\`
  - `Controllers/`: Controllers extending `Core\Controller` (`DefaultController`, `ErrorController`).
  - `Models/`: Models extending `Core\Model` (`TestModel`).
  - `Views/`: Twig templates (`layout.twig`, `home/index.twig`, `errors/404.twig`, `errors/500.twig`).
- `Libs/` → `Libs\` (optional custom libraries).
- `public/`: Web document root (`index.php`, `.htaccess`, static assets).
- `tests/` → `Tests\` (PHPUnit test suite + `tests/bootstrap.php`).

`Core\UntrustedHostException` identifies invalid or untrusted request hosts and is returned as HTTP 400 by the front controller.

## Request Lifecycle & Routing

1. `public/index.php` converts PHP errors into `\ErrorException`, loads `.env` via `Core\Env::boot(ROOT . '.env', 'production')`, sets `ENVIRONMENT` (`APP_ENV`, defaults to `'production'`), obtains the canonical base URL from `Core\Request` (`APP_URL` or exact `TRUSTED_HOSTS` is required in production), sends headers through `Core\SecurityHeaders`, and runs `(new Core\Application())->start_app()`.
2. `Core\Application::splitUrl()` parses `REQUEST_URI` path (ignoring query strings) into:
   - Controller: `ucfirst($segment0) . 'Controller'` in `Application\Controllers\` (defaults to `DefaultController`).
   - Action: `$segment1` (defaults to `index`; numeric segments are prefixed with `_`, e.g., `/error/404` → `ErrorController::_404()`).
   - Params: remaining path segments passed positionally to the action.
3. Security checks in `Core\Application::invokeAction()`:
   - Rejects invalid controller/action names (alphanumeric/underscore only; blocks path traversal).
   - Blocks `__*` magic methods, non-public methods, and methods declared on `Core\Application` or `Core\Controller`.
   - Requires `#[HttpMethod([...])]` attributes; rejects static methods and returns `405 Method Not Allowed` with `Allow` on verb mismatch.
   - Verifies the CSRF token (`_token` POST field or `X-CSRF-Token` header) for `POST`/`PUT`/`PATCH`/`DELETE` and returns `403` before the action runs, unless the action declares `#[SkipCsrf]`.
   - Converts typed scalar path parameters strictly; invalid, missing, or extra parameters return 404.
   - Missing routes invoke `ErrorController::_404()` directly with HTTP `404` (no 302 redirect loop).

## How to Use & Extend

### Create a Controller

Place `<Name>Controller.php` in `Application/Controllers/` extending `Core\Controller`:

```php
<?php

declare(strict_types=1);

namespace Application\Controllers;

use Core\Controller;
use Core\HttpMethod;
use Core\Validator;

class UserController extends Controller
{
    #[HttpMethod(['GET', 'HEAD'])]
    public function show(string $id): void
    {
        $this->view('users/show', ['id' => $id]);
    }

    #[HttpMethod(['POST'])]
    public function store(): void
    {
        // The router has already rejected requests without a valid CSRF token (HTTP 403).
        $errors = $this->validate($_POST, [
            'email' => Validator::rule()->email(),
            'name' => Validator::rule()->stringType()->notBlank(),
        ]);

        if ($errors !== []) {
            $this->json(['errors' => $errors], 422);
            return;
        }

        $this->redirect('user/show/1');
        return;
    }
}
```

### Create a Model (Doctrine DBAL 4)

Extend `Core\Model` and use DBAL 4 QueryBuilder methods (`executeQuery()`, `executeStatement()`, `fetchAssociative()`, `fetchAllAssociative()` — **do not** use removed DBAL 2/3 `execute()` or `fetch(\PDO::FETCH_OBJ)`):

```php
<?php

declare(strict_types=1);

namespace Application\Models;

use Core\Model;

class UserModel extends Model
{
    public function __construct()
    {
        parent::__construct('default'); // uses DB_* env vars; 'analytics' uses DB_ANALYTICS_*
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->db()->createQueryBuilder()
            ->select('id', 'name')
            ->from('users')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
```

### Create a View (Twig 3)

Add `.twig` templates under `Application/Views/`. Templates extend `layout.twig`, have HTML auto-escaping enabled, and receive `{{ url }}`, `{{ csrf_token() }}`, `{{ csrf_field() }}`, and `{{ csp_nonce() }}`.

### Configuration via `.env`

All configuration lives in `.env` (see `.env.example`):

- `APP_ENV`: `development` or `production` (defaults to production; production disables `display_errors` and renders `errors/500.twig`).
- `APP_URL` or comma-separated exact `TRUSTED_HOSTS`: public origin/host allowlist; prefer `APP_URL` behind TLS-terminating proxies.
- `SESSION_IDLE_TIMEOUT`: session inactivity timeout in seconds (defaults to 1800).
- `SESSION_ABSOLUTE_TIMEOUT`: maximum session lifetime in seconds regardless of activity (defaults to 28800).
- Missing or unknown `APP_ENV` values are treated as production (`Core\Env::isProduction()`); non-production environments without `APP_URL`/`TRUSTED_HOSTS` only accept loopback hosts.
- `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET` (MySQL defaults to `utf8mb4`), `DB_PATH`, `DB_MEMORY`.
- PDO MySQL TLS options: `DB_SSL_CA`, `DB_SSL_CERT`, `DB_SSL_KEY`, `DB_SSL_CIPHER`, `DB_SSL_VERIFY_SERVER_CERT`, `DB_SSL_REQUIRED` (named connections use the matching `DB_<NAME>_SSL_*` prefix). In production, remote `pdo_mysql` hosts require TLS settings unless `DB_SSL_REQUIRED=false`.
- Named connections: `DB_<UPPER_NAME>_*` (e.g., `DB_ANALYTICS_DRIVER`).
- `MAIL_*`: Mail settings.

There is no YAML config directory; do not reintroduce `config/*.yml`.

## Coding Standards & Quality Gates

- Every PHP file **must** include `declare(strict_types=1);` (placed after any file-level docblock per PSR-12).
- Keep all code compliant with **PSR-12** (`phpcs.xml`) and **PHPStan level 8** (`phpstan.neon`).
- **Security rules**:
  - Never interpolate raw `$_SERVER['HTTP_HOST']` or unescaped user input into headers or HTML.
  - Keep `cache/` directory permissions at `0755` (never `0777`) and never commit `.env` or `cache/`; the rate limiter's `cache/rate-limits/` subdirectory is private.
  - Always use `Controller::redirect()` for redirects (blocks external open redirects and CRLF injection).
  - Every routed action must declare `#[HttpMethod([...])]`; restrict state-changing actions to `#[HttpMethod(['POST'])]` (or `PUT`/`PATCH`/`DELETE`), which the router CSRF-protects automatically. Use `#[SkipCsrf]` only for actions authenticated without session cookies (e.g., signed webhooks).
  - `Core\Model::$db` is protected; use `$this->db()` in models.
  - Point the web server document root to `public/`; keep source, secrets, and uploads outside the publicly served tree, or disable script execution for upload locations.
  - Use `Core\RateLimiter` for fixed-window throttling; it does not implement a complete authentication system.
- Note on **Respect\Validation 3**: rules use `ValidatorBuilder::init()` / `Validator::rule()`, `notBlank()` (not `notEmpty()`), `isValid()` / `validate()` returning `ResultQuery` (`hasFailed()`, `getMessage()`).

## Essential Commands

Run before finishing any change:

```bash
composer validate --strict
composer check
```

`composer check` runs:
1. `composer lint` — `php -l` syntax check across `Core`, `Application`, `public`, `tests`
2. `composer phpstan` — PHPStan level 8 static analysis
3. `composer cs` — PHP_CodeSniffer PSR-12 check (`composer cs-fix` auto-fixes)
4. `composer test` — PHPUnit 13 test suite
5. `composer audit` — Dependency vulnerability audit

To run the local dev server:

```bash
composer serve
```
