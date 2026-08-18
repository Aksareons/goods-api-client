<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient;

use Checkbox\GoodsApiClient\Exception\GoodsApiClientException;
use Checkbox\GoodsApiClient\Exception\GoodsApiServerException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Transport + auth headers + error classification for the Goods-accounting API.
 * Endpoint-specific classes (Groups, Goods, Transactions, ...) live in each consuming
 * app and extend this - this package deliberately doesn't ship them, see README.
 */
abstract class AbstractGoodsApiClient
{
    private const HEADER_ORGANIZATION_ID = 'X-Organization-ID';
    private const HEADER_LANGUAGE = 'X-Localization-Language';
    private const HEADER_USER_ID = 'X-User-ID';
    private const HEADER_USER_FULLNAME = 'X-User-Fullname';
    private const HEADER_CLIENT_NAME = 'x-client-name';
    private const HEADER_CLIENT_VERSION = 'x-client-version';

    // TODO: temporary header for backward compatibility with CBX (enables Decimal format responses).
    // Remove once CBX migrates off it - see GoodsApiRequestContext::$isPosbox.
    private const HEADER_IS_POSBOX = 'X-Is-Posbox';

    public function __construct(
        protected readonly HttpClientInterface $httpClient,
        protected readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $jsonData
     * @param array<string, mixed> $options
     *
     * @throws GoodsApiClientException
     * @throws GoodsApiServerException
     */
    protected function request(
        HttpMethod $method,
        string $path,
        array $jsonData,
        GoodsApiRequestContext $context,
        array $options = [],
    ): ResponseInterface {
        $options = $this->applyContextHeaders($options, $context);

        if ([] !== $jsonData) {
            $options['json'] = $jsonData;
        }

        try {
            $response = $this->httpClient->request($method->value, $path, $options);
            $response->getContent();

            return $response;
        } catch (ClientExceptionInterface $exception) {
            $this->logger->error('Goods API client error', ['exception' => $exception]);

            $response = $exception->getResponse();

            throw new GoodsApiClientException(
                statusCode: $response->getStatusCode(),
                responseBody: $response->getContent(false),
                previous: $exception,
            );
        } catch (ServerExceptionInterface $exception) {
            $this->logger->error('Goods API server error', ['exception' => $exception]);

            $response = $exception->getResponse();

            throw new GoodsApiServerException(
                statusCode: $response->getStatusCode(),
                responseBody: $response->getContent(false),
                previous: $exception,
            );
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Goods API transport error', ['exception' => $exception]);

            throw new GoodsApiServerException(previous: $exception);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function applyContextHeaders(array $options, GoodsApiRequestContext $context): array
    {
        $headers = $options['headers'] ?? [];

        $headers[self::HEADER_ORGANIZATION_ID] = $context->organizationId;

        if (null !== $context->locale) {
            $headers[self::HEADER_LANGUAGE] = $context->locale;
        }

        if (null !== $context->userId) {
            $headers[self::HEADER_USER_ID] = $context->userId;
        }

        if (null !== $context->userFullName) {
            $headers[self::HEADER_USER_FULLNAME] = $context->userFullName;
        }

        if (null !== $context->clientName) {
            $headers[self::HEADER_CLIENT_NAME] = $context->clientName;
        }

        if (null !== $context->clientVersion) {
            $headers[self::HEADER_CLIENT_VERSION] = $context->clientVersion;
        }

        if ($context->isPosbox) {
            $headers[self::HEADER_IS_POSBOX] = 'true';
        }

        $options['headers'] = $headers;

        return $options;
    }

    /**
     * limit/offset(=page number) -> limit/offset(=row offset), as Goods-accounting expects.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    protected function toRowOffset(array $payload): array
    {
        if (isset($payload['limit'], $payload['offset'])) {
            $page = max(0, (int) $payload['offset'] - 1);
            $payload['offset'] = $payload['limit'] * $page;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $query
     */
    protected function buildQueryString(array $query): string
    {
        if ([] === $query) {
            return '';
        }

        $parts = [];

        foreach ($query as $key => $values) {
            if (\is_array($values)) {
                if (array_is_list($values)) {
                    foreach ($values as $value) {
                        $parts[] = urlencode((string) $key) . '=' . urlencode((string) $value);
                    }

                    continue;
                }

                foreach ($values as $k => $v) {
                    $parts[] = urlencode((string) $key) . '[' . urlencode((string) $k) . ']=' . urlencode((string) $v);
                }
            } else {
                $parts[] = urlencode((string) $key) . '=' . urlencode((string) $values);
            }
        }

        return '?' . implode('&', $parts);
    }

    /**
     * Normalizes a Goods-accounting paginated envelope ({results, meta|limit/offset/total_items})
     * into {data, meta: {itemsPerPage, currentPage, totalItems}}.
     *
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    protected function unwrapPage(array $content): array
    {
        $meta = $content['meta'] ?? [];

        $limit = $meta['limit'] ?? $content['limit'] ?? 1;
        $offset = $meta['offset'] ?? $content['offset'] ?? 0;
        $totalItems = $meta['total_items'] ?? $content['total_items'] ?? 0;

        $currentPage = $limit > 0 ? (int) floor($offset / $limit) + 1 : 1;

        $data = [
            'meta' => [
                'itemsPerPage' => $limit,
                'currentPage' => $currentPage,
                'totalItems' => $totalItems,
            ],
            'data' => $content['results'],
        ];

        if (isset($content['custom_info'])) {
            $data['custom_info'] = $content['custom_info'];
        }

        return $data;
    }
}
