<?php

namespace Flyokai\ShopwareConnector;

final readonly class ChannelConfig
{
    public function __construct(
        public string $url,
        public string $accessToken,
        public bool $verifyPeer = true,
        public float $connectTimeoutSeconds = 10.0,
    ) {
    }
}
