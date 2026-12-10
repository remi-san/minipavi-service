<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

use MiniPaviService\Core\Context\RefusedContextException;

/**
 * A context the service signed, sent back after its lifetime (ContextSigner::verify()): it
 * isn't restored, and is refused (RefusedContextException) as a forged one
 * (ForgedContextException) is: logged as a warning, and responded to with Service's error
 * response, FrameworkMessage::Error on line 0
 */
final class ExpiredContextException extends \RuntimeException implements RefusedContextException {}
