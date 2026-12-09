<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use Psr\Http\Message\ServerRequestInterface;

/**
 * URLs of the service for a request: the script, the gateway's next URL, and the URL asked
 * for, their scheme and host from origin: the service's URL (ServiceUrl), or the request's
 * (RequestOrigin)
 */
final readonly class RequestUrl
{
    public function __construct(
        private Origin $origin,
    ) {}

    /**
     * URL of the script serving the request, without query: the next URL for the gateway, and
     * the folder of what the service serves next to it (e.g. the HTML client's font). Without
     * the path after the script (PATH_INFO), which PHP_SELF ends with when a server sends
     * every path to the script (PHP's built-in server, php -S: /index.php/fonts/Minitel.ttf)
     */
    public function script(ServerRequestInterface $request): string
    {
        $script = ServerParam::of($request, name: 'PHP_SELF');
        $pathInfo = ServerParam::of($request, name: 'PATH_INFO');
        if ($pathInfo !== '' && str_ends_with($script, $pathInfo)) {
            $script = substr($script, offset: 0, length: -\strlen($pathInfo));
        }

        return $this->origin->forRequest($request) . $script;
    }

    /**
     * URL asked for, with its query
     */
    public function current(ServerRequestInterface $request): string
    {
        return $this->origin->forRequest($request) . ServerParam::of($request, name: 'REQUEST_URI');
    }
}
