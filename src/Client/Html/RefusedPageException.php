<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\RefusedRequestException;

/**
 * A page the browser posted back that HtmlForm doesn't read (HtmlForm::read()): one of its
 * values over its bound, or a screen drawing too many cells. Anyone can post one: it is
 * refused (RefusedRequestException), logged as a warning and responded to with Service's error
 * response, on a blank page.
 */
final class RefusedPageException extends \RuntimeException implements RefusedRequestException {}
