<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

/**
 * A context that can't be read (ContextSerializer::unserialize()): not JSON, or not a JSON
 * object. Refused (RefusedContextException): logged as a warning, and responded to with
 * Service's error response, FrameworkMessage::Error on line 0. A context the service didn't
 * sign is a ForgedContextException, one past its lifetime an ExpiredContextException, and one
 * at a route the router doesn't have an UnknownRouteException.
 */
final class UnreadableContextException extends \RuntimeException implements RefusedContextException {}
