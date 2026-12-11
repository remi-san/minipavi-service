<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway;

use MiniPaviService\MiniPaviServiceException;

/**
 * A request refused, as anyone can send it: one with a context that isn't restored
 * (Core\Context\RefusedContextException), or a page the web client doesn't read
 * (Client\Html\RefusedPageException). It isn't an error of the service: Service logs it as a
 * warning (Service::refused()), and responds to it with its error response
 * (FrameworkMessage::Error on line 0).
 */
interface RefusedRequestException extends MiniPaviServiceException {}
