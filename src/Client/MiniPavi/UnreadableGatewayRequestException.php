<?php

declare(strict_types=1);

namespace MiniPaviService\Client\MiniPavi;

use MiniPaviService\Gateway\RefusedRequestException;

/**
 * A request posted as the gateway's whose body MiniPaviCli can't decode
 * (MiniPaviCliGateway::read()): not JSON, or nested deeper than it reads. Anyone can post one:
 * it is refused (RefusedRequestException), logged as a warning and responded to with Service's
 * error response, FrameworkMessage::Error on line 0. Its previous exception says why it
 * couldn't be decoded.
 */
final class UnreadableGatewayRequestException extends \RuntimeException implements RefusedRequestException {}
