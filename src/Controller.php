<?php

declare(strict_types=1);

namespace MiniPaviService;

use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\Parameters\ParametersType;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\State;

/**
 * Runs on a request of the user, and returns what comes next. It declares the types of its
 * states and parameters, which the Request gives back typed. initialState() and
 * parametersType() must not use its properties, so that a lazy controller stays unbuilt.
 *
 * @template TState of State
 * @template TParameters of Parameters
 */
interface Controller
{
    /**
     * State of the controller when it starts, or starts again (ChangePage leaving it, a
     * state its enum doesn't have): a case of the enum of its states
     *
     * @return TState
     */
    public function initialState(): State;

    /**
     * Type of its parameters (e.g. ParametersType::of(PageParameters::class), or
     * ParametersType::none())
     *
     * @return ParametersType<TParameters>
     */
    public function parametersType(): ParametersType;

    /**
     * @param Request<TState, TParameters> $request
     *
     * @return Response<TState>
     */
    public function run(Request $request): Response;
}
