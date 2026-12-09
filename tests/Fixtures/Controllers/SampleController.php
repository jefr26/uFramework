<?php

declare(strict_types=1);

namespace Tests\Fixtures\Controllers;

use Core\Controller;
use Core\HttpMethod;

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
