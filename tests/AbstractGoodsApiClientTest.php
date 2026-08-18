<?php

declare(strict_types=1);

namespace Checkbox\GoodsApiClient\Tests;

use Checkbox\GoodsApiClient\AbstractGoodsApiClient;
use Checkbox\GoodsApiClient\Exception\GoodsApiClientException;
use Checkbox\GoodsApiClient\Exception\GoodsApiServerException;
use Checkbox\GoodsApiClient\GoodsApiRequestContext;
use Checkbox\GoodsApiClient\HttpMethod;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AbstractGoodsApiClientTest extends TestCase
{
    public function testSendsOrganizationAndOptionalHeaders(): void
    {
        $capturedHeaders = null;

        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$capturedHeaders) {
            $capturedHeaders = $options['headers'];

            return new MockResponse('{"id":"1"}');
        });

        $client = $this->makeClient($httpClient);
        $context = new GoodsApiRequestContext(
            organizationId: 'org-1',
            locale: 'uk',
            userId: 'user-1',
            userFullName: 'Test User',
            clientName: 'posbox',
            clientVersion: '1.2.3',
            isPosbox: true,
        );

        $client->publicRequest(HttpMethod::GET, '/api/v1/groups', [], $context);

        self::assertContains('X-Organization-ID: org-1', $capturedHeaders);
        self::assertContains('X-Localization-Language: uk', $capturedHeaders);
        self::assertContains('X-User-ID: user-1', $capturedHeaders);
        self::assertContains('X-User-Fullname: Test User', $capturedHeaders);
        self::assertContains('x-client-name: posbox', $capturedHeaders);
        self::assertContains('x-client-version: 1.2.3', $capturedHeaders);
        self::assertContains('X-Is-Posbox: true', $capturedHeaders);
    }

    public function testOmitsOptionalHeadersWhenNotProvided(): void
    {
        $capturedHeaders = null;

        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$capturedHeaders) {
            $capturedHeaders = $options['headers'];

            return new MockResponse('{}');
        });

        $client = $this->makeClient($httpClient);
        $client->publicRequest(HttpMethod::GET, '/api/v1/groups', [], new GoodsApiRequestContext(organizationId: 'org-1'));

        self::assertContains('X-Organization-ID: org-1', $capturedHeaders);
        self::assertFalse($this->headerPresent($capturedHeaders, 'X-User-ID'));
        self::assertFalse($this->headerPresent($capturedHeaders, 'X-Is-Posbox'));
    }

    public function test4xxIsWrappedAsClientException(): void
    {
        $httpClient = new MockHttpClient(fn () => new MockResponse('{"error":"not found"}', ['http_code' => 404]));
        $client = $this->makeClient($httpClient);

        try {
            $client->publicRequest(HttpMethod::GET, '/api/v1/groups/missing', [], new GoodsApiRequestContext(organizationId: 'org-1'));
            self::fail('Expected GoodsApiClientException');
        } catch (GoodsApiClientException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame(['error' => 'not found'], $exception->getResponseData());
        }
    }

    public function test5xxIsWrappedAsServerException(): void
    {
        $httpClient = new MockHttpClient(fn () => new MockResponse('oops', ['http_code' => 502]));
        $client = $this->makeClient($httpClient);

        try {
            $client->publicRequest(HttpMethod::GET, '/api/v1/groups', [], new GoodsApiRequestContext(organizationId: 'org-1'));
            self::fail('Expected GoodsApiServerException');
        } catch (GoodsApiServerException $exception) {
            self::assertSame(502, $exception->getStatusCode());
        }
    }

    public function testUnwrapPageNormalizesEnvelope(): void
    {
        $client = $this->makeClient(new MockHttpClient());

        $result = $client->publicUnwrapPage([
            'results' => [['id' => 1], ['id' => 2]],
            'meta' => ['limit' => 20, 'offset' => 20, 'total_items' => 45],
        ]);

        self::assertSame(['id' => 1], $result['data'][0]);
        self::assertSame(2, $result['meta']['currentPage']);
        self::assertSame(45, $result['meta']['totalItems']);
    }

    private function makeClient(MockHttpClient $httpClient): TestableGoodsApiClient
    {
        return new TestableGoodsApiClient($httpClient, new NullLogger());
    }

    /**
     * @param array<int, string> $headers
     */
    private function headerPresent(array $headers, string $name): bool
    {
        foreach ($headers as $header) {
            if (str_starts_with($header, $name . ':')) {
                return true;
            }
        }

        return false;
    }
}

final class TestableGoodsApiClient extends AbstractGoodsApiClient
{
    public function publicRequest(HttpMethod $method, string $path, array $jsonData, GoodsApiRequestContext $context): array
    {
        return $this->request($method, $path, $jsonData, $context)->toArray(false);
    }

    public function publicUnwrapPage(array $content): array
    {
        return $this->unwrapPage($content);
    }
}
