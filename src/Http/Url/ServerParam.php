<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The server parameters of a request (headers, host, URI...), as RequestUrl and RequestOrigin
 * read them
 *
 * @internal
 */
final readonly class ServerParam
{
    private function __construct() {}

    /**
     * The server parameter name of the request as text, '' if missing
     */
    public static function of(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getServerParams()[$name] ?? '';

        return \is_string($value) ? $value : '';
    }
}
