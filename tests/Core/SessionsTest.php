<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core;

use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Sessions;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sessions::class)]
final class SessionsTest extends TestCase
{
    public function testThePageChangesAllowedCantBeNegative(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('The page changes allowed in one request can\'t be negative: -1');

        $router = Routers::showing(new Vdt('home'));
        new Sessions(new ContextSerializer($router), $router, -1);
    }
}
