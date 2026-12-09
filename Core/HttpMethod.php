<?php

declare(strict_types=1);

namespace Core;

use Attribute;

/**
 * Declare which HTTP methods are permitted for a controller action.
 *
 * Method names are trimmed, converted to uppercase, and deduplicated when the attribute is created.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class HttpMethod
{
    /** @var list<string> */
    public array $methods;

    /**
     * Create an HTTP method restriction for a routed controller action.
     *
     * @param list<string>|string $methods One or more alphabetic HTTP method names.
     * @throws \InvalidArgumentException If no methods are provided or a name contains non-letters.
     */
    public function __construct(array|string $methods)
    {
        $list = is_array($methods) ? $methods : [$methods];
        $normalized = array_map(static fn (string $method): string => strtoupper(trim($method)), $list);
        foreach ($normalized as $method) {
            if (preg_match('/^[A-Z]+$/', $method) !== 1) {
                throw new \InvalidArgumentException('HTTP methods must contain only letters.');
            }
        }
        if ($normalized === []) {
            throw new \InvalidArgumentException('At least one HTTP method is required.');
        }

        $this->methods = array_values(array_unique($normalized));
    }
}
