# goods-api-client

Base HTTP client (transport, auth headers, error classification) for calling the Goods-accounting
API from any service. Deliberately scoped to just the transport layer - it does not ship endpoint
classes (Groups, Goods, Transactions, ...). Each consuming app defines its own endpoint classes by
extending `AbstractGoodsApiClient` and calling `$this->request(...)`.

## Why no endpoint classes here

Every consumer needs a different subset of the Goods-accounting API, and posbox alone has 25+
endpoint classes with app-specific business logic layered on top (translation of error codes,
warehouse enrichment from its own DB, etc.). Only the transport/auth/error-handling plumbing is
actually duplicated between services today, so that's what's shared. If a second consumer ends up
needing the exact same endpoint (e.g. `Groups`, `Goods`), that's a candidate to promote into this
package later - not before.

## Usage

```php
use Checkbox\GoodsApiClient\AbstractGoodsApiClient;
use Checkbox\GoodsApiClient\GoodsApiRequestContext;
use Checkbox\GoodsApiClient\HttpMethod;

final class GoodsGroupsApiClient extends AbstractGoodsApiClient
{
    public function getGroupsTree(GoodsApiRequestContext $context, string $warehouseId): array
    {
        return $this->request(
            method: HttpMethod::GET,
            path: '/api/v1/groups/tree' . $this->buildQueryString(['warehouse_id' => $warehouseId]),
            jsonData: [],
            context: $context,
        )->toArray();
    }
}
```

`GoodsApiRequestContext` carries only what the caller actually has - a service-to-service caller
passes just `organizationId`; a request made on behalf of a logged-in user can also pass
`userId`/`userFullName`. Nothing is pulled implicitly from ambient state (no `Security`, no
request stack) - that dependency was the reason the original posbox client couldn't be reused
as-is by a backend service with no logged-in user.

Errors are not translated - `GoodsApiClientException` (4xx) / `GoodsApiServerException` (5xx,
timeouts) carry the raw status code and response body (`getResponseData()` for a best-effort JSON
decode). Consuming apps map these to their own user-facing/translated exceptions.

## Installing

Not on Packagist - add it as a VCS repository:

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/Aksareons/goods-api-client.git"}
    ],
    "require": {
        "checkbox/goods-api-client": "^1.0"
    }
}
```
