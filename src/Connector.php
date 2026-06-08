<?php

namespace Flyokai\ShopwareConnector;

use Amp\ByteStream\StreamChannel;
use Amp\Future;
use Amp\Socket;
use Amp\Socket\ClientTlsContext;
use Amp\Socket\ConnectContext;
use Amp\TimeoutCancellation;
use Flyokai\AmpChannelDispatcher\DefaultDispatcherChannel;
use Flyokai\AmpChannelDispatcher\DefaultErrorHandler;
use Flyokai\AmpChannelDispatcher\Dispatcher;
use Flyokai\AmpChannelDispatcher\Dispatcher\ContextFactory;
use Flyokai\AmpChannelDispatcher\Dispatcher\ContextFactoryImpl;
use Flyokai\AmpChannelDispatcher\DispatcherChannel;
use Flyokai\AmpChannelDispatcher\DispatcherException;
use Flyokai\AmpChannelDispatcher\ErrorHandler;
use Flyokai\AmpChannelDispatcher\Request;
use Flyokai\AmpChannelDispatcher\RequestHandler;
use Flyokai\ShopwareConnector\Exception\ConnectionFailed;
use Flyokai\ShopwareConnector\Handshake\AccessTokenHandshake;
use League\Uri\Http as HttpUri;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Revolt\EventLoop;

/**
 * Shopware-side channel-dispatcher client.
 *
 * Lazily opens a TCP StreamChannel to the Flyokai data-service URL, performs the
 * AccessToken first-message handshake, and starts a Dispatcher run loop in the AMPHP
 * event loop. sendRequest() returns a Future<Response> resolved when the matching
 * response arrives on the channel.
 */
final class Connector
{
    private bool $started = false;
    private bool $stopped = false;
    private ?Dispatcher $dispatcher = null;
    private ?DispatcherChannel $dispatcherChannel = null;

    public function __construct(
        private readonly ChannelConfig $config,
        private readonly RequestHandler $incomingRequestHandler = new NullRequestHandler,
        private readonly ErrorHandler $errorHandler = new DefaultErrorHandler,
        private readonly ContextFactory $contextFactory = new ContextFactoryImpl,
        private readonly LoggerInterface $logger = new NullLogger,
    ) {
    }

    public function sendRequest(Request $request): ?Future
    {
        $this->start();
        return $this->dispatcher()->sendRequest($request);
    }

    public function start(): void
    {
        if ($this->stopped) {
            throw new DispatcherException('Connector was stopped.');
        }
        if ($this->started) {
            return;
        }
        $dispatcher = $this->dispatcher();
        EventLoop::queue(static function () use ($dispatcher) {
            $dispatcher->run();
        });
        $this->started = true;
    }

    public function stop(): void
    {
        if (!$this->stopped) {
            $this->dispatcher?->stop();
            $this->stopped = true;
        }
    }

    public function __destruct()
    {
        $this->stop();
    }

    private function dispatcher(): Dispatcher
    {
        return $this->dispatcher ??= Dispatcher::selfFactory(
            channel: $this->dispatcherChannel(),
            requestHandler: $this->incomingRequestHandler,
            errorHandler: $this->errorHandler,
            contextFactory: $this->contextFactory,
            logger: $this->logger,
        );
    }

    private function dispatcherChannel(): DispatcherChannel
    {
        return $this->dispatcherChannel ??= $this->openChannel();
    }

    private function openChannel(): DispatcherChannel
    {
        $cancellation = new TimeoutCancellation($this->config->connectTimeoutSeconds);
        $uri = HttpUri::new($this->config->url);
        $scheme = strtolower((string)$uri->getScheme());
        $host = (string)$uri->getHost();
        if ($host === '') {
            throw new ConnectionFailed(sprintf('Channel URL has no host: %s', $this->config->url));
        }
        $port = $uri->getPort() ?? match ($scheme) {
            'https', 'tls', 'ssl' => 443,
            default => 1439,
        };
        $tls = (new ClientTlsContext($host));
        if (!$this->config->verifyPeer) {
            $tls = $tls->withoutPeerVerification();
        }
        $connectContext = (new ConnectContext)->withTlsContext($tls);
        $address = $host . ':' . $port;
        try {
            $socket = in_array($scheme, ['ssl', 'tls', 'https'], true)
                ? Socket\connectTls($address, $connectContext, $cancellation)
                : Socket\connect($address, $connectContext, $cancellation);
        } catch (\Throwable $e) {
            throw new ConnectionFailed(sprintf('Failed to open channel to %s: %s', $address, $e->getMessage()), 0, $e);
        }
        $channel = new StreamChannel($socket, $socket);
        (new AccessTokenHandshake($this->config->accessToken))->perform($channel, $cancellation);
        return new DefaultDispatcherChannel($channel);
    }
}

