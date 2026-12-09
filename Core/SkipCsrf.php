<?php

declare(strict_types=1);

namespace Core;

use Attribute;

/**
 * Exempt a routed controller action from the automatic CSRF check on state-changing methods.
 *
 * `Core\Application` verifies a CSRF token for POST, PUT, PATCH, and DELETE requests before invoking
 * an action. This marker attribute (no arguments) disables that check for the decorated action only.
 * Use it solely for actions authenticated without session cookies, such as signed webhooks or APIs
 * using `Authorization` bearer tokens, and verify that authentication inside the action.
 *
 * ```php
 * #[HttpMethod(['POST'])]
 * #[SkipCsrf]
 * public function webhook(): void
 * {
 *     // Verify the request signature before processing the payload.
 * }
 * ```
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class SkipCsrf
{
}
