<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient\Exception;

/**
 * Goods-accounting responded with a 4xx status.
 */
final class GoodsApiClientException extends GoodsApiException
{
    public function __construct(int $statusCode, ?string $responseBody, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: $statusCode,
            responseBody: $responseBody,
            message: "Goods API client error (HTTP {$statusCode})",
            previous: $previous,
        );
    }
}
