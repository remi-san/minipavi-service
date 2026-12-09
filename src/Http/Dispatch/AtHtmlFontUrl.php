<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Dispatch;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Http\Url\UrlAttribute;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A request for the URL of the HTML client's font (HtmlFont::url()), next to the service's
 * script, whatever its query
 */
final readonly class AtHtmlFontUrl implements RequestMatcher
{
    /**
     * The script's URL is the service's (UrlAttribute::Service), but the path after it: a
     * server sending every path to the script (PHP's built-in server, php -S) gives the font's
     * as PATH_INFO, which PHP_SELF ends with (/Svc/index.php/fonts/Minitel.ttf)
     *
     * @throws \LogicException if the request didn't go through WithUrls
     */
    public function matches(ServerRequestInterface $request): bool
    {
        $serviceUrl = UrlAttribute::Service->of($request);
        $pathInfo = $request->getServerParams()['PATH_INFO'] ?? null;
        if (\is_string($pathInfo) && $pathInfo !== '' && str_ends_with($serviceUrl, $pathInfo)) {
            $serviceUrl = substr($serviceUrl, offset: 0, length: -\strlen($pathInfo));
        }

        return HtmlFont::isAt(UrlAttribute::Current->of($request), $serviceUrl);
    }
}
