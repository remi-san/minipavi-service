<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

use MiniPaviService\Core\Context\RefusedContextException;

/**
 * A context the service didn't sign (ContextSigner::verify()): it isn't restored, and is
 * refused (RefusedContextException) as a context that can't be read
 * (Core\Context\UnreadableContextException) is: logged as a warning, and responded to with
 * Service's error response, FrameworkMessage::Error on line 0
 */
final class ForgedContextException extends \RuntimeException implements RefusedContextException {}
