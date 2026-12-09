<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use MiniPaviService\InvalidValueException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The public URL of the service (SERVICE_URL), whose scheme and host RequestUrl takes, whatever
 * the request says. Immutable.
 */
final readonly class ServiceUrl implements Origin
{
    // scheme://host[:port] of the URL, its scheme in lower case
    private string $origin;

    /**
     * @param string $serviceUrl public URL of the service, without path, e.g.
     *                           https://minitel.example.org
     *
     * @throws InvalidValueException for a URL that isn't a scheme (http or https) and a host,
     *                               with a port or not
     */
    public function __construct(string $serviceUrl)
    {
        $parts = parse_url($serviceUrl);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (
            $parts === false
            || !\in_array($scheme, ['http', 'https'], strict: true)
            || !array_key_exists('host', $parts)
            || !\in_array($parts['path'] ?? '', ['', '/'], strict: true)
            || array_key_exists('query', $parts)
            || array_key_exists('fragment', $parts)
            || array_key_exists('user', $parts)
        ) {
            throw new InvalidValueException(
                "SERVICE_URL \"{$serviceUrl}\" must be the scheme and host of the service, e.g. https://minitel.example.org",
            );
        }

        $this->origin =
            $scheme . '://' . $parts['host'] . (array_key_exists('port', $parts) ? ':' . $parts['port'] : '');
    }

    /**
     * scheme://host[:port] of the service's URL, whatever the request
     */
    public function forRequest(ServerRequestInterface $request): string
    {
        return $this->origin;
    }
}
