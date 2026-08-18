<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient\Exception;

abstract class GoodsApiException extends \RuntimeException
{
    public function __construct(
        private readonly ?int $statusCode,
        private readonly ?string $responseBody,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    /**
     * Best-effort decode of the response body. Returns null if it isn't valid JSON -
     * callers that need to inspect specific error codes/fields do it against this.
     */
    public function getResponseData(): ?array
    {
        if (null === $this->responseBody || '' === $this->responseBody) {
            return null;
        }

        try {
            $data = json_decode($this->responseBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }
}
