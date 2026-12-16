<?php

declare(strict_types=1);

namespace MiniPaviService\Client\MiniPavi;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Vdt;

/**
 * The MiniPavi gateway through the static MiniPaviCli, used unchanged, and the only class
 * calling it: what MiniPaviCli writes is captured as the body of the HTTP response.
 */
final readonly class MiniPaviCliGateway implements MiniPaviGateway
{
    /**
     * The request read by MiniPaviCli::start(), as it decoded it: values that aren't text
     * become empty. A background call is read too, rather than MiniPaviCli exiting on it.
     * MiniPaviCli reads it from PHP's globals, not from a request it could be given: the body
     * from php://input, and the User-Agent from $_SERVER (it sends any other than MiniPAVI's
     * to its emulator and exits, which the Dispatcher's FromMiniPaviGateway prevents)
     *
     * @throws UnreadableGatewayRequestException for a body MiniPaviCli can't decode
     */
    public function read(): GatewayRequest
    {
        try {
            MiniPaviCli::start(ignoreWMState: false);
        } catch (\JsonException $e) {
            throw new UnreadableGatewayRequestException('Cannot read the request: ' . $e->getMessage(), previous: $e);
        }

        // As (array) would: no content is an empty list, a single value a list of one. It is
        // decoded as objects: an array is always a list
        $content = MiniPaviCli::$content ?? [];
        $lines = [];
        foreach (\is_array($content) ? $content : [$content] as $line) {
            $lines[] = self::text($line);
        }

        return new GatewayRequest(
            GatewayRequest::keyOf(self::text(MiniPaviCli::$fctn)),
            $lines,
            self::text(MiniPaviCli::$context),
            new Terminal(
                self::text(MiniPaviCli::$remoteAddr),
                self::textOrNull(MiniPaviCli::$typeSocket),
                self::textOrNull(MiniPaviCli::$versionMinitel),
            ),
        );
    }

    /**
     * What MiniPaviCli::send() writes for the response, without command
     */
    public function waitForKey(Vdt $vdt, string $next, string $context): string
    {
        return self::send($vdt, $next, $context);
    }

    /**
     * What MiniPaviCli::send() writes for the response, with MiniPavi's command reading the
     * field (InputTxt, InputMsg)
     */
    public function readInput(Vdt $vdt, string $next, string $context, InputCommand $command): string
    {
        return self::send($vdt, $next, $context, cmd: self::inputCmd($command));
    }

    /**
     * What MiniPaviCli::send() writes for the response, with MiniPavi's command reading the
     * form (InputForm): its fields' positions, lengths, prefill and masks, in order (no
     * mask: '')
     */
    public function readForm(Vdt $vdt, string $next, string $context, FormCommand $command): string
    {
        $form = $command->form;

        return self::send(
            $vdt,
            $next,
            $context,
            cmd: MiniPaviCli::createInputFormCmd(
                array_map(static fn(FormField $field) => $field->span->start->col, $form->fields),
                array_map(static fn(FormField $field) => $field->span->start->row, $form->fields),
                array_map(static fn(FormField $field) => $field->span->length, $form->fields),
                FunctionKey::masks(...$form->validWith),
                $form->display->cursor,
                $form->display->spaceChar,
                $form->textsOf($command->prefill),
                array_map(static fn(FormField $field) => $field->mask->character ?? '', $form->fields),
            ),
        );
    }

    /**
     * What MiniPaviCli::send() writes for the response, with the service as the next URL,
     * called directly in the command's mode
     */
    public function callService(Vdt $vdt, string $context, ServiceCallCommand $command): string
    {
        return self::send($vdt, $command->url, $context, directCall: $command->mode);
    }

    /**
     * What MiniPaviCli::send() writes, captured. Its command is built before. Should the send
     * fail, its buffer is closed all the same, and what it wrote dropped: what is written next
     * (e.g. an error page) is output, not caught in it
     *
     * @param ?array<string, mixed> $cmd MiniPavi's command, if any
     * @param ?CallMode $directCall how the next URL is called at once, if it is
     */
    private static function send(
        Vdt $vdt,
        string $next,
        string $context,
        ?array $cmd = null,
        ?CallMode $directCall = null,
    ): string {
        ob_start();
        try {
            MiniPaviCli::send(
                $vdt->toString(),
                $next,
                $context,
                // The gateway echoes what the user types: no response turns it off
                echo: true,
                cmd: $cmd,
                directCall: $directCall->value ?? false,
            );

            // A string here (false only without a buffer)
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * MiniPavi's command reading the field: InputTxt for a text field, with its mask (no
     * mask: ''), InputMsg for a message (never masked)
     *
     * @return array<string, mixed>
     */
    private static function inputCmd(InputCommand $command): array
    {
        $field = $command->field;
        $validWith = FunctionKey::masks(...$field->validWith);
        if ($field->isMessage()) {
            return MiniPaviCli::createInputMsgCmd(
                $field->span->start->col,
                $field->span->start->row,
                $field->span->length,
                $field->lines,
                $validWith,
                $field->display->cursor,
                $field->display->spaceChar,
                $command->prefill->texts(),
            );
        }

        return MiniPaviCli::createInputTxtCmd(
            $field->span->start->col,
            $field->span->start->row,
            $field->span->length,
            $validWith,
            $field->display->cursor,
            $field->display->spaceChar,
            char: $field->mask->character ?? '',
            preFill: $command->prefill->texts()[0] ?? '',
        );
    }

    /**
     * A value of the gateway's request (decoded JSON) as text: '' if it is not a scalar
     */
    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function textOrNull(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) $value : null;
    }
}
