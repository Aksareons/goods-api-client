<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient\Exception;

/**
 * Goods-accounting responded with a 5xx status, or the request otherwise failed on the transport level.
 */
final class GoodsApiServerException extends GoodsApiException
{
    public function __construct(?int $statusCode = null, ?string $responseBody = null, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: $statusCode,
            responseBody: $responseBody,
            message: 'Goods API server error',
            previous: $previous,
        );
    }
}
