<?php

namespace Flyokai\ShopwareConnector;

use Flyokai\AmpChannelDispatcher\Request;
use Flyokai\AmpChannelDispatcher\RequestHandler;
use Flyokai\AmpChannelDispatcher\Response;

/**
 * Default RequestHandler used when the Shopware side does not expect server-initiated
 * requests. Throws if a server pushes a request — surfaces a misconfiguration loudly
 * rather than silently dropping the message.
 */
final class NullRequestHandler implements RequestHandler
{
    public function handleRequest(Request $request): Response
    {
        throw new \LogicException(sprintf(
            'Received unexpected server-initiated request %s; Shopware connector does not handle inbound requests.',
            $request::class,
        ));
    }
}
