<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

use MiniPaviService\Gateway\RefusedRequestException;

/**
 * A context sent back that isn't restored (ContextSerializer::unserialize()): one that can't
 * be read (UnreadableContextException), one the service didn't sign
 * (Signing\ForgedContextException), or one past its lifetime
 * (Signing\ExpiredContextException). Anyone can send one, so it is a refused request
 * (RefusedRequestException): Service logs it as a warning, and responds to it with its error
 * response (FrameworkMessage::Error on line 0).
 */
interface RefusedContextException extends RefusedRequestException {}
