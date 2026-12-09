<?php

declare(strict_types=1);

namespace Tests;

use Core\SecurityHeaders;
use PHPUnit\Framework\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function testCspContainsRequiredRestrictionsAndNonce(): void
    {
        $nonce = SecurityHeaders::nonce();
        $policy = SecurityHeaders::contentSecurityPolicy();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{20,}$/', $nonce);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("'nonce-{$nonce}'", $policy);
        $this->assertStringNotContainsString("'unsafe-inline'", $policy);
    }
}
