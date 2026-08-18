<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient;

/**
 * Per-request auth/context headers. Callers build this from whatever identifies
 * the caller in their own app (logged-in user, service-to-service organizationId only, etc.) -
 * this package has no opinion on where the values come from.
 */
final readonly class GoodsApiRequestContext
{
    public function __construct(
        public string $organizationId,
        public ?string $locale = null,
        public ?string $userId = null,
        public ?string $userFullName = null,
        public ?string $clientName = null,
        public ?string $clientVersion = null,
        public bool $isPosbox = false,
    ) {
    }
}
