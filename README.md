# flyokai/shopware-connector

Shopware-side channel-dispatcher client for Flyokai marketplace services. Clean-room Flyokai package built directly on `flyokai/amp-channel-dispatcher` — no legacy package dependencies.

Used by the `FlyokaiMarketplaceCore` Shopware plugin to talk to the Flyokai async service over a TCP channel-dispatcher socket (port 1439 by default), with an `AccessToken` first-message handshake.

## Public API

- `Flyokai\ShopwareConnector\Connector` — opens StreamChannel, performs handshake, exposes `sendRequest(ServiceRequest): Future<ServiceResponse>`.
- `Flyokai\ShopwareConnector\ChannelConfig` — value object: `string $url`, `string $accessToken`.

## License

Proprietary — see `LICENSE`.
