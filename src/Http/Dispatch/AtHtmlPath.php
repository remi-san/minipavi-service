<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Dispatch;

use MiniPaviService\Client\Html\HtmlPath;
use MiniPaviService\Http\Url\UrlAttribute;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A request for a path of the HTML client (HtmlPath: its pages, or their font), in the
 * folder of the service's script, whatever its query
 */
final readonly class AtHtmlPath implements RequestMatcher
{
    public function __construct(
        private HtmlPath $path,
    ) {}

    /**
     * @throws \LogicException if the request didn't go through WithUrls
     */
    public function matches(ServerRequestInterface $request): bool
    {
        return $this->path->isAt(UrlAttribute::Current->of($request), UrlAttribute::Service->of($request));
    }
}
