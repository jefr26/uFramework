<?php

declare(strict_types=1);

namespace Tests;

use Core\HttpMethod;
use PHPUnit\Framework\TestCase;

final class HttpMethodTest extends TestCase
{
    public function testNormalizesAndDeduplicatesMethods(): void
    {
        $attribute = new HttpMethod(['get', 'POST', 'GET']);

        $this->assertSame(['GET', 'POST'], $attribute->methods);
    }

    public function testRejectsEmptyOrMalformedMethods(): void
    {
        try {
            new HttpMethod([]);
            $this->fail('An empty method list should be rejected.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(\InvalidArgumentException::class);
        new HttpMethod('GET,POST');
    }
}
