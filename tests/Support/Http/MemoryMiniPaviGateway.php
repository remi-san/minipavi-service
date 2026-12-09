<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Client\MiniPavi\MiniPaviGateway;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Vdt\Vdt;

/**
 * Gateway giving a request (or failing to read it), and keeping what it is sent in $sent:
 * each response as the name of the method sending it, then its arguments. It writes each
 * response as "response <n>".
 */
final class MemoryMiniPaviGateway implements MiniPaviGateway
{
    /** @var list<list<mixed>> */
    public array $sent = [];

    public int $reads = 0;

    public function __construct(
        private readonly GatewayRequest|\Exception $request = new \Exception('Nothing to read'),
    ) {}

    public function read(): GatewayRequest
    {
        ++$this->reads;
        if ($this->request instanceof \Exception) {
            throw $this->request;
        }

        return $this->request;
    }

    public function waitForKey(Vdt $vdt, string $next, string $context): string
    {
        return $this->sent(['waitForKey', $vdt, $next, $context]);
    }

    public function readInput(Vdt $vdt, string $next, string $context, InputCommand $command): string
    {
        return $this->sent(['readInput', $vdt, $next, $context, $command]);
    }

    public function readForm(Vdt $vdt, string $next, string $context, FormCommand $command): string
    {
        return $this->sent(['readForm', $vdt, $next, $context, $command]);
    }

    public function callService(Vdt $vdt, string $context, ServiceCallCommand $command): string
    {
        return $this->sent(['callService', $vdt, $context, $command]);
    }

    /**
     * @param list<mixed> $response
     */
    private function sent(array $response): string
    {
        $this->sent[] = $response;

        return 'response ' . \count($this->sent);
    }
}
