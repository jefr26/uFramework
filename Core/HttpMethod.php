<?php

declare(strict_types=1);

namespace Core;

use Attribute;

/**
 * Attribute to restrict a controller action to specific HTTP methods.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class HttpMethod
{
    /** @var list<string> */
    public array $methods;

    /**
     * @param list<string>|string $methods
     */
    public function __construct(array|string $methods)
    {
        $list = is_array($methods) ? $methods : [$methods];
        $this->methods = array_map(
            static fn (string $method): string => strtoupper(trim($method)),
            $list
        );
    }
}
