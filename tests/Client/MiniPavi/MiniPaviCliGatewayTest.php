<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\MiniPavi;

use MiniPaviService\Client\MiniPavi\MiniPaviCliGateway;
use MiniPaviService\Client\MiniPavi\UnreadableGatewayRequestException;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\PhpInput;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Against the real MiniPaviCli: the gateway's request is the JSON MiniPavi posts (the body
 * of the HTTP request, php://input), the response what MiniPaviCli::send() writes.
 */
#[CoversClass(MiniPaviCliGateway::class)]
final class MiniPaviCliGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        // MiniPaviCli::start() sends other user agents to the emulator
        $_SERVER['HTTP_USER_AGENT'] = 'MiniPAVI';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_USER_AGENT']);
    }

    public function testReadsTheRequest(): void
    {
        $request = $this->read([
            'fctn' => 'ENVOI',
            'content' => ['ab', 'cd'],
            'context' => '{"route":"home"}',
            'remoteAddr' => 'CALLFROM 0102030405',
            'typesocket' => 'websocket',
            'versionminitel' => 'Cv5',
        ]);

        self::assertSame(FunctionKey::Send, $request->key);
        self::assertSame(['ab', 'cd'], $request->content);
        self::assertSame('{"route":"home"}', $request->context);
        self::assertSame('CALLFROM 0102030405', $request->terminal->remoteAddr);
        // A websocket with a known Minitel: its version read too
        self::assertTrue($request->terminal->isAdapter());
        self::assertFalse($this->read(['typesocket' => 'websocket', 'versionminitel' => '???'])->terminal->isAdapter());
    }

    public function testValuesThatAreNotTextBecomeEmpty(): void
    {
        $request = $this->read([
            'fctn' => null,
            'context' => ['not', 'text'],
            'remoteAddr' => null,
            'typesocket' => new \stdClass(),
            'versionminitel' => null,
        ]);

        self::assertSame([null, ''], [$request->key, $request->context]);
        self::assertSame('', $request->terminal->remoteAddr);
        // Nothing known of the connection
        self::assertFalse($request->terminal->isAdapter() || $request->terminal->isTelnetOrPhone());
        // A version that isn't text is none (not '', which a websocket would take as known)
        self::assertFalse(
            $this->read(['typesocket' => 'websocket', 'versionminitel' => ['Cv5']])->terminal->isAdapter(),
        );
        // A connection type that isn't text is none (not 'other', telnet or phone)
        self::assertFalse($this->read(['typesocket' => ['other']])->terminal->isTelnetOrPhone());
    }

    public function testAVersionThatIsANumberIsReadAsItsText(): void
    {
        // A known Minitel, as '5' would be
        self::assertTrue($this->read(['typesocket' => 'websocket', 'versionminitel' => 5])->terminal->isAdapter());
    }

    public function testContentIsAListOfTexts(): void
    {
        self::assertSame(['one line'], $this->read(['content' => 'one line'])->content);
        self::assertSame(['a', '12', '', ''], $this->read(['content' => ['a', 12, null, ['x']]])->content);
        // An object is a value that isn't text
        self::assertSame([''], $this->read(['content' => ['line' => 'a']])->content);
        self::assertSame([], $this->read(['content' => null])->content);
        self::assertSame([], $this->read([])->content);
    }

    /**
     * In a separate process: MiniPaviCli::start() would exit on it, unless told not to
     */
    #[RunInSeparateProcess]
    public function testReadsABackgroundCallTheServiceDoesntRespondTo(): void
    {
        self::assertSame(ConnectionCode::BackgroundCall, $this->read(['fctn' => 'BGCALL-WM-1'])->key);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableBodies(): iterable
    {
        yield 'not JSON' => ['not JSON', 'Syntax error'];
        yield 'no body' => ['', 'Syntax error'];
        // MiniPaviCli decodes 10 levels at most
        yield 'nested too deep' => [
            str_repeat('[', times: 11) . str_repeat(']', times: 11),
            'Maximum stack depth exceeded',
        ];
    }

    /**
     * Anyone can post such a body: it is refused, keeping why it couldn't be decoded
     */
    #[DataProvider('unreadableBodies')]
    public function testRefusesARequestItCantDecode(string $body, string $reason): void
    {
        try {
            PhpInput::read($body, static fn() => (new MiniPaviCliGateway())->read());
            self::fail('The request was read');
        } catch (UnreadableGatewayRequestException $refusal) {
            self::assertInstanceOf(RefusedRequestException::class, $refusal);
            self::assertSame('Cannot read the request: ' . $reason, $refusal->getMessage());
            $previous = $refusal->getPrevious();
            self::assertInstanceOf(\JsonException::class, $previous);
            self::assertSame($reason, $previous->getMessage());
        }
    }

    public function testSendsTheResponse(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->waitForKey(
            new Vdt('Hello'),
            'http://services/Svc/index.php',
            '{"route":"home"}',
        ));

        self::assertSame(base64_encode('Hello'), $response['content']);
        self::assertSame('{"route":"home"}', $response['context']);
        self::assertSame('http://services/Svc/index.php', $response['next']);
        self::assertSame('no', $response['directcall']);
        self::assertSame('on', $response['echo']);
        self::assertArrayNotHasKey('COMMAND', $response);
    }

    public function testSendsATextFieldAsInputTxt(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readInput(
            new Vdt('Code ?'),
            'http://services/Svc/index.php',
            '{}',
            new InputCommand(
                new InputField(new Span(new Position(20, 5), 10), validWith: [FunctionKey::Send, FunctionKey::Next]),
                InputValues::lines('abc'),
            ),
        ));

        self::assertSame(
            [
                'name' => 'InputTxt',
                'param' => [
                    'x' => 5,
                    'y' => 20,
                    'l' => 10,
                    'char' => '',
                    'spacechar' => '.',
                    'prefill' => 'abc',
                    'cursor' => 'on',
                    'validwith' => FunctionKey::masks(FunctionKey::Send, FunctionKey::Next),
                ],
            ],
            $response['COMMAND'],
        );
    }

    public function testSendsAMessageFieldAsInputMsg(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readInput(
            new Vdt('Message ?'),
            'http://services/Svc/index.php',
            '{}',
            new InputCommand(
                new InputField(
                    new Span(new Position(13, 1), 40),
                    lines: 2,
                    validWith: [FunctionKey::Send],
                    display: new InputDisplay(cursor: false),
                ),
                InputValues::lines('l1', 'l2'),
            ),
        ));

        self::assertSame(
            [
                'name' => 'InputMsg',
                'param' => [
                    'x' => 1,
                    'y' => 13,
                    'w' => 40,
                    'h' => 2,
                    'spacechar' => '.',
                    'prefill' => ['l1', 'l2'],
                    'cursor' => 'off',
                    'validwith' => FunctionKey::Send->mask(),
                ],
            ],
            $response['COMMAND'],
        );
    }

    public function testSendsAFormAsInputForm(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readForm(
            new Vdt('Nom ?'),
            'http://services/Svc/index.php',
            '{"route":"form"}',
            new FormCommand(
                new InputForm(
                    [
                        new FormField('name', new Span(new Position(6, 8), 15)),
                        new FormField('city', new Span(new Position(8, 8), 20)),
                        new FormField('code', new Span(new Position(10, 8))),
                    ],
                    validWith: [FunctionKey::Guide],
                    display: new InputDisplay(cursor: false, spaceChar: '_'),
                ),
                InputValues::fields(['code' => '75', 'name' => 'Rémi']),
            ),
        ));

        self::assertSame(base64_encode('Nom ?'), $response['content']);
        self::assertSame('{"route":"form"}', $response['context']);
        self::assertSame('http://services/Svc/index.php', $response['next']);
        self::assertSame('no', $response['directcall']);
        // The fields in their order, each prefilled by its name; Sommaire always validates
        self::assertSame(
            [
                'name' => 'InputForm',
                'param' => [
                    'x' => [8, 8, 8],
                    'y' => [6, 8, 10],
                    'l' => [15, 20, 33],
                    'spacechar' => '_',
                    // No field masked
                    'char' => ['', '', ''],
                    'prefill' => ['Rémi', '', '75'],
                    'cursor' => 'off',
                    'validwith' => FunctionKey::masks(FunctionKey::Guide, FunctionKey::Summary),
                ],
            ],
            $response['COMMAND'],
        );
    }

    public function testSendsAMaskedTextFieldWithItsMask(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readInput(
            new Vdt('Mot de passe ?'),
            'http://services/Svc/index.php',
            '{}',
            new InputCommand(new InputField(new Span(new Position(20, 5), 10), mask: new Mask('*'))),
        ));

        self::assertIsArray($response['COMMAND']);
        self::assertSame('InputTxt', $response['COMMAND']['name']);
        self::assertIsArray($response['COMMAND']['param']);
        self::assertSame('*', $response['COMMAND']['param']['char']);
        self::assertSame('', $response['COMMAND']['param']['prefill']);
    }

    public function testSendsTheMaskOfEachFieldOfAForm(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readForm(
            new Vdt(''),
            'http://services/Svc/index.php',
            '{}',
            new FormCommand(new InputForm([
                new FormField('login', new Span(new Position(6, 8), 15)),
                new FormField('password', new Span(new Position(8, 8), 15), new Mask('#')),
                new FormField('code', new Span(new Position(10, 8), 4), new Mask(' ')),
            ])),
        ));

        self::assertIsArray($response['COMMAND']);
        self::assertIsArray($response['COMMAND']['param']);
        // In the order of the fields, none for a field that isn't masked
        self::assertSame(['', '#', ' '], $response['COMMAND']['param']['char']);
    }

    public function testSendsAFormWithTheCursorAndDotsByDefault(): void
    {
        $response = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->readForm(
            new Vdt(''),
            'http://services/Svc/index.php',
            '{}',
            new FormCommand(new InputForm([new FormField('name', new Span(new Position(6, 8), 15))])),
        ));

        self::assertIsArray($response['COMMAND']);
        self::assertIsArray($response['COMMAND']['param']);
        self::assertSame('on', $response['COMMAND']['param']['cursor']);
        self::assertSame('.', $response['COMMAND']['param']['spacechar']);
        self::assertSame([''], $response['COMMAND']['param']['prefill']);
        self::assertSame(
            FunctionKey::masks(FunctionKey::Send, FunctionKey::Summary),
            $response['COMMAND']['param']['validwith'],
        );
    }

    public function testCallsTheNextUrlAtOnce(): void
    {
        $connect = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->callService(
            new Vdt(''),
            '{}',
            new ServiceCallCommand('https://example.org/service', CallMode::Connect),
        ));
        $direct = $this->sent(static fn(MiniPaviCliGateway $gateway) => $gateway->callService(
            new Vdt(''),
            '{}',
            new ServiceCallCommand('https://example.org/service', CallMode::Direct),
        ));

        self::assertSame(['https://example.org/service', 'yes-cnx'], [$connect['next'], $connect['directcall']]);
        self::assertSame(['yes', 'on'], [$direct['directcall'], $direct['echo']]);
        self::assertArrayNotHasKey('COMMAND', $connect);
    }

    /**
     * In a separate process: MiniPaviCli is replaced by one whose send() fails, before the real
     * one is loaded
     */
    #[RunInSeparateProcess]
    public function testClosesItsBufferWhenTheSendFails(): void
    {
        require \dirname(__DIR__, levels: 2) . '/fixtures/minipavi-cli/MiniPaviCli.inc';
        $level = ob_get_level();

        try {
            (new MiniPaviCliGateway())->waitForKey(new Vdt('Hello'), 'http://services/Svc/index.php', '{}');
            self::fail('The send failed');
        } catch (\RuntimeException $error) {
            self::assertSame('MiniPaviCli::send() failed', $error->getMessage());
        }

        // What is written next (e.g. the error page) is output, not caught in the gateway's
        // buffer; what the failed send wrote is not
        self::assertSame($level, ob_get_level());
        $this->expectOutputString('');
    }

    public function testIsTheOnlyFacadeOfMiniPaviCli(): void
    {
        $src = \dirname(__DIR__, levels: 3) . '/src/';
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, flags: \FilesystemIterator::SKIP_DOTS),
        );
        $users = [];
        foreach ($files as $file) {
            // A file's info is its path as text
            $path = (string) $file;
            // The library's class, not the namespace Client\MiniPavi of the framework's classes
            if (!preg_match('/(?<!\w)(?<!\w\\\\)MiniPavi\\\\MiniPaviCli(?!\w)/', (string) file_get_contents($path))) {
                continue;
            }
            $users[] = substr($path, \strlen($src));
        }
        sort($users);

        self::assertSame(['Client/MiniPavi/MiniPaviCliGateway.php'], $users);
    }

    /**
     * The request read from what MiniPavi posts: these values of its PAVI object
     *
     * @param array<string, mixed> $pavi
     */
    private function read(array $pavi): GatewayRequest
    {
        return PhpInput::read(
            json_encode(['PAVI' => (object) $pavi], \JSON_THROW_ON_ERROR),
            static fn() => (new MiniPaviCliGateway())->read(),
        );
    }

    /**
     * The response MiniPavi is sent, decoded
     *
     * @param \Closure(MiniPaviCliGateway): string $send sends a response through the gateway
     *
     * @return array<mixed>
     */
    private function sent(\Closure $send): array
    {
        ob_start();
        try {
            $body = $send(new MiniPaviCliGateway());
        } finally {
            $output = (string) ob_get_clean();
        }
        // What MiniPaviCli writes is the body of the response, not output
        self::assertSame('', $output);
        $sent = json_decode($body, associative: true);

        return \is_array($sent) ? $sent : self::fail("Not a response: {$body}");
    }
}
