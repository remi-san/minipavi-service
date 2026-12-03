<?php

declare(strict_types=1);

namespace MiniPaviService;

/**
 * An error of the framework, which each of its exceptions implements beside its SPL parent. A
 * mistake in a service's code is a \LogicException instead, to fix rather than catch.
 */
interface MiniPaviServiceException extends \Throwable {}
