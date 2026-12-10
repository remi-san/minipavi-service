<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Response;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Flow;
use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\State;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\ReadingCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Vdt\Vdt;

/**
 * Sends Videotex content and a command to the gateway: reading an input field or a form
 * (readInput()), what the user types coming back to this controller; or calling another
 * service (connectTo()), which leaves the session: a new session's context is sent instead of
 * this one's, and the user comes back as a new connection
 *
 * @template-covariant TState of State
 *
 * @extends KeepingResponse<TState>
 */
final readonly class RunCommand extends KeepingResponse
{
    /**
     * @param Vdt $vdt Videotex content (empty: none)
     * @param Command $command e.g. Page::inputCommand(); WaitForKeyCommand: only the content is
     *                         sent
     * @param ?TState $state state this controller keeps (null: its initial state); given, as
     *                      it depends on the command: ControllerState::ReadInput to read
     *                      what a ReadingCommand brings back. Kept in the context the command
     *                      sends (Command::contextSent()): not in a call to another service,
     *                      which sends a new session's
     * @param ?Parameters $parameters parameters this controller keeps; null: their defaults
     */
    public function __construct(
        private Vdt $vdt,
        private Command $command,
        ?State $state,
        ?Parameters $parameters = null,
    ) {
        parent::__construct($state, $parameters);
    }

    /**
     * Sends Videotex content and a command reading an input field or a form
     * (Page::inputCommand(); null for a page without input: only the content is sent); what
     * is typed comes back to this controller, in the state kept: ControllerState::ReadInput
     * by default, which a controller with its own State enum replaces with one of its states.
     * The response of a page, whether it has an input or not; for content that reads none,
     * without a page, new DisplayPage($vdt) sends the same
     *
     * @template T of State = ControllerState::ReadInput
     *
     * @param T $state
     *
     * @return self<T>
     */
    public static function readInput(
        Vdt $vdt,
        ?ReadingCommand $command,
        State $state = ControllerState::ReadInput,
        ?Parameters $parameters = null,
    ): self {
        return new self($vdt, $command ?? new WaitForKeyCommand(), $state, $parameters);
    }

    /**
     * Connects the user to another service, at url, after showing vdt (e.g. a message on
     * line 0), as a new connection: with a new session's context (CallMode::contextSent()), at
     * the default route and keeping nothing, rather than this one's, which the other service
     * mustn't read. What the user typed last still goes to it: the gateway sends it with each
     * call, and only a command reading an input clears it. Nothing is kept for when the user
     * comes back: that is a new connection too, starting a new session at the default route.
     *
     * @return self<never>
     */
    public static function connectTo(string $url, Vdt $vdt = new Vdt()): self
    {
        return new self($vdt, new ServiceCallCommand($url, CallMode::Connect), state: null);
    }

    protected function next(Flow $flow): GatewayResponse
    {
        return $flow->respond($this->vdt, $this->command);
    }
}
