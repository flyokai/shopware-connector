<?php

namespace Flyokai\ShopwareConnector\Handshake;

use Amp\ByteStream\StreamChannel;
use Amp\Cancellation;
use Flyokai\AmpChannelDispatcher\ErrorResponse;
use Flyokai\DataServiceMessage\Request\AccessToken;
use Flyokai\DataServiceMessage\Response\AccessGranted;
use Flyokai\ShopwareConnector\Exception\HandshakeFailed;

/**
 * First-message handshake for an outbound channel-dispatcher connection.
 * Sends AccessToken($token); expects AccessGranted; throws HandshakeFailed on rejection.
 */
final class AccessTokenHandshake
{
    public function __construct(
        private readonly string $accessToken,
    ) {
    }

    public function perform(StreamChannel $channel, ?Cancellation $cancellation = null): void
    {
        $channel->send(new AccessToken($this->accessToken));
        $result = $channel->receive($cancellation);
        if ($result instanceof ErrorResponse) {
            throw new HandshakeFailed($result->message ?: 'Channel handshake rejected', (int)($result->code ?? 0));
        }
        if (!$result instanceof AccessGranted) {
            throw new HandshakeFailed(sprintf(
                'Unexpected first response from channel: %s',
                is_object($result) ? $result::class : gettype($result),
            ));
        }
    }
}
