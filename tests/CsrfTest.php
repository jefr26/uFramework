<?php

declare(strict_types=1);

namespace Tests;

use Core\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenGenerationAndVerification(): void
    {
        $token = Csrf::token();

        $this->assertSame(64, strlen($token));
        $this->assertTrue(Csrf::verify($token));
        $this->assertFalse(Csrf::verify('invalid-token'));
        $this->assertFalse(Csrf::verify(''));
        $this->assertFalse(Csrf::verify(null));
    }

    public function testRegenerateInvalidatesPreviousToken(): void
    {
        $first = Csrf::token();
        $second = Csrf::regenerate();

        $this->assertNotSame($first, $second);
        $this->assertFalse(Csrf::verify($first));
        $this->assertTrue(Csrf::verify($second));
    }
}
