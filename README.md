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
- Built-in CSRF protection (`Core\Csrf` and `{{ csrf_token() }}` in Twig)
- HTTP method restrictions via `#[Core\HttpMethod]` attribute
- Security headers, Host Header validation, and production error handling

## Installation

```bash
composer install
cp .env.example .env
```

Edit `.env` to configure `APP_ENV`, database (`DB_*`), and mail (`MAIL_*`) settings.

> **Web Server Note:** Always point your virtual host `DocumentRoot` to the `public/` directory. In production, set `APP_ENV=production`.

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

