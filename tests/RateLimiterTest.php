<?php

declare(strict_types=1);

namespace Tests;

use Core\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $key;

    protected function setUp(): void
    {
        $this->key = 'phpunit-' . bin2hex(random_bytes(12));
    }

    public function testAllowsOnlyConfiguredNumberWithinWindow(): void
    {
        $this->assertTrue(RateLimiter::allow($this->key, 2, 60));
        $this->assertTrue(RateLimiter::allow($this->key, 2, 60));
        $this->assertFalse(RateLimiter::allow($this->key, 2, 60));
    }

    public function testRejectsInvalidLimits(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RateLimiter::allow('', 0, 0);
    }

    public function testStartsANewWindowAfterThePreviousOneExpires(): void
    {
        $this->assertTrue(RateLimiter::allow($this->key, 1, 1));
        $this->assertFalse(RateLimiter::allow($this->key, 1, 1));

        sleep(2);

        $this->assertTrue(RateLimiter::allow($this->key, 1, 1));
    }
}
