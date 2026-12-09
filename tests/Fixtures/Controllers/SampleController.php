<?php

declare(strict_types=1);

namespace Tests\Fixtures\Controllers;

use Core\Controller;
use Core\HttpMethod;
use Core\SkipCsrf;

final class SampleController extends Controller
{
    #[HttpMethod(['GET'])]
    public function show(int $id): void
    {
        echo 'id=' . $id;
    }

    #[HttpMethod(['GET'])]
    public function active(bool $active): void
    {
        echo $active ? 'active=yes' : 'active=no';
    }

    #[HttpMethod(['GET'])]
    public function rate(float $value): void
    {
        echo 'rate=' . $value;
    }

    #[HttpMethod(['GET'])]
    public function untyped(): void
    {
        echo 'untyped';
    }

    /** State-changing action protected by the router's automatic CSRF check; echoes `stored`. */
    #[HttpMethod(['POST', 'PUT', 'PATCH', 'DELETE'])]
    public function store(): void
    {
        echo 'stored';
    }

    /** POST action exempted from the automatic CSRF check via `#[SkipCsrf]`; echoes `webhook`. */
    #[HttpMethod(['POST'])]
    #[SkipCsrf]
    public function webhook(): void
    {
        echo 'webhook';
    }

    public function unannotated(): void
    {
        echo 'unannotated';
    }

    #[HttpMethod(['GET'])]
    public static function staticAction(): void
    {
        echo 'static';
    }
}
