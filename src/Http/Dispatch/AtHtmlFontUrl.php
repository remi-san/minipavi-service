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
     * @throws \LogicException if the request didn't go through WithUrls
     */
    public function matches(ServerRequestInterface $request): bool
    {
        return HtmlFont::isAt(UrlAttribute::Current->of($request), UrlAttribute::Service->of($request));
    }
}
