<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

use MiniPaviService\MiniPaviServiceException;

/**
 * A context the service signed, sent back after its lifetime (ContextSigner::verify()): it
 * isn't restored, and is responded to as a forged one (ForgedContextException) is, with
 * Service's error response: logged as an error, FrameworkMessage::Error on line 0
 */
final class ExpiredContextException extends \RuntimeException implements MiniPaviServiceException {}
