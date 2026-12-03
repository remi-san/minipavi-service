<?php

declare(strict_types=1);

namespace MiniPaviService;

/**
 * A value the framework can't take, e.g. a position off the screen, or a placeholder naming
 * an unknown variable
 */
final class InvalidValueException extends \InvalidArgumentException implements MiniPaviServiceException {}
