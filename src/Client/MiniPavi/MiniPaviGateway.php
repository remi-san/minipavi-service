<?php

declare(strict_types=1);

namespace MiniPaviService\Client\MiniPavi;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Vdt\Vdt;

/**
 * The MiniPavi gateway, as MiniPaviClient reads its request and sends it the response, with
 * a method per command (as MiniPaviCommandWriter sends them): MiniPaviCliGateway, through the
 * static MiniPaviCli. Each sends the content and the context of the response, and returns what
 * is sent to the gateway: the body of the HTTP response.
 */
interface MiniPaviGateway
{
    /**
     * Reads the gateway's request (the body of the HTTP request), from where the gateway
     * gets it: MiniPaviCliGateway from PHP's globals, as MiniPaviCli does. A background call
     * (ConnectionCode::BackgroundCall) is read too: the service gives it no response
     *
     * @throws RefusedRequestException for a request it can't read, as anyone can send one
     *     (MiniPaviCliGateway: an UnreadableGatewayRequestException for a body that isn't JSON),
     *     logged as a warning and responded to with Service's error response
     */
    public function read(): GatewayRequest;

    /**
     * Sends the response, the gateway then waiting for the user's next key and calling next
     * with it
     *
     * @return string what is sent to the gateway: the body of the HTTP response
     */
    public function waitForKey(Vdt $vdt, string $next, string $context): string;

    /**
     * Sends the response, the gateway then reading the command's field and calling next with
     * what was typed
     *
     * @return string what is sent to the gateway: the body of the HTTP response
     */
    public function readInput(Vdt $vdt, string $next, string $context, InputCommand $command): string;

    /**
     * Sends the response, the gateway then reading the command's form and calling next with
     * what was typed in each field
     *
     * @return string what is sent to the gateway: the body of the HTTP response
     */
    public function readForm(Vdt $vdt, string $next, string $context, FormCommand $command): string;

    /**
     * Sends the response, the gateway then calling the command's service at once, without
     * waiting for the user; with the response's context, a new session's for a call as a new
     * connection (CallMode::contextSent())
     *
     * @return string what is sent to the gateway: the body of the HTTP response
     */
    public function callService(Vdt $vdt, string $context, ServiceCallCommand $command): string;
}
