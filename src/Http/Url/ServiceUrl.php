<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use MiniPaviService\InvalidValueException;

/**
 * The public URL of the service (SERVICE_URL), which RequestUrl takes the scheme and host of
 * instead of the request's
 *
 * @internal
 */
final readonly class ServiceUrl
{
    private function __construct() {}

    /**
     * scheme://host[:port] of the URL, its scheme in lower case
     *
     * @throws InvalidValueException for a URL that isn't a scheme (http or https) and a host,
     *                               with a port or not
     */
    public static function origin(string $serviceUrl): string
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

        return $scheme . '://' . $parts['host'] . (array_key_exists('port', $parts) ? ':' . $parts['port'] : '');
    }
}
