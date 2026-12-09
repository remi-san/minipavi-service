<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use MiniPaviService\InvalidValueException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The scheme and host of the service's URLs taken from the request, for local development: the
 * host from its Host header, which any client can set to another host. The scheme is https
 * when the request came over TLS (HTTPS, port 443), or with X-Forwarded-Proto https from one of
 * trustedProxies only, as any client could send it. Immutable.
 */
final readonly class RequestOrigin implements Origin
{
    private TrustedProxies $proxies;

    /**
     * @param string $trustedProxies IP addresses or ranges (10.0.0.0/8), separated by commas
     *                               (TRUSTED_PROXIES)
     *
     * @throws InvalidValueException for a trusted proxy that isn't an IP address or range
     */
    public function __construct(string $trustedProxies = '')
    {
        $this->proxies = new TrustedProxies($trustedProxies);
    }

    /**
     * scheme://host of the request, the host as its Host header gives it
     */
    public function forRequest(ServerRequestInterface $request): string
    {
        return $this->scheme($request) . '://' . ServerParam::of($request, name: 'HTTP_HOST');
    }

    private function scheme(ServerRequestInterface $request): string
    {
        $https = strtolower(ServerParam::of($request, name: 'HTTPS'));
        if (
            !\in_array($https, ['', '0', 'off'], strict: true)
            || (int) ServerParam::of($request, name: 'SERVER_PORT') === 443
        ) {
            return 'https';
        }
        if (
            $this->proxies->trust(ServerParam::of($request, name: 'REMOTE_ADDR'))
            && strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https'
        ) {
            return 'https';
        }

        return 'http';
    }
}
