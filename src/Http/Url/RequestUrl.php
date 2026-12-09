<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use MiniPaviService\InvalidValueException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * URLs of the service for a request: the script, the gateway's next URL, and the URL asked
 * for. X-Forwarded-Proto is trusted only from trustedProxies, as any client could send it;
 * serviceUrl, when set, gives the scheme and host instead of the request.
 */
final readonly class RequestUrl
{
    // scheme://host[:port] of serviceUrl, null to take them from the request
    private ?string $origin;

    private TrustedProxies $proxies;

    /**
     * @param ?string $serviceUrl public URL of the service, without path (SERVICE_URL)
     * @param string $trustedProxies IP addresses or ranges (10.0.0.0/8), separated by commas
     *                               (TRUSTED_PROXIES)
     *
     * @throws InvalidValueException for a serviceUrl that isn't a scheme and host, or a trusted
     *                               proxy that isn't an IP address or range
     */
    public function __construct(?string $serviceUrl = null, string $trustedProxies = '')
    {
        $this->origin = $serviceUrl === null ? null : ServiceUrl::origin($serviceUrl);
        $this->proxies = new TrustedProxies($trustedProxies);
    }

    /**
     * URL of the script serving the request, without query: the next URL for the gateway, and
     * the folder of what the service serves next to it (e.g. the HTML client's font). Without
     * the path after the script (PATH_INFO), which PHP_SELF ends with when a server sends
     * every path to the script (PHP's built-in server, php -S: /index.php/fonts/Minitel.ttf)
     */
    public function script(ServerRequestInterface $request): string
    {
        $script = self::server($request, name: 'PHP_SELF');
        $pathInfo = self::server($request, name: 'PATH_INFO');
        if ($pathInfo !== '' && str_ends_with($script, $pathInfo)) {
            $script = substr($script, offset: 0, length: -\strlen($pathInfo));
        }

        return $this->requestOrigin($request) . $script;
    }

    /**
     * URL asked for, with its query
     */
    public function current(ServerRequestInterface $request): string
    {
        return $this->requestOrigin($request) . self::server($request, name: 'REQUEST_URI');
    }

    private function requestOrigin(ServerRequestInterface $request): string
    {
        return $this->origin ?? $this->scheme($request) . '://' . self::server($request, name: 'HTTP_HOST');
    }

    private function scheme(ServerRequestInterface $request): string
    {
        $https = strtolower(self::server($request, name: 'HTTPS'));
        if (
            !\in_array($https, ['', '0', 'off'], strict: true)
            || (int) self::server($request, name: 'SERVER_PORT') === 443
        ) {
            return 'https';
        }
        if (
            $this->proxies->trust(self::server($request, name: 'REMOTE_ADDR'))
            && strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https'
        ) {
            return 'https';
        }

        return 'http';
    }

    // A server parameter (headers, host, URI...) as text, '' if missing
    private static function server(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getServerParams()[$name] ?? '';

        return \is_string($value) ? $value : '';
    }
}
