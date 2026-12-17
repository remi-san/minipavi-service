<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\PostedBound;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LogLevel;

/**
 * The size of what the browser posts back with the HTML view's page, which may be anything:
 * each hidden value is read up to HtmlForm::MAX_POSTED_BYTES, its context up to
 * HtmlForm::MAX_POSTED_CONTEXT_BYTES, and a page posted with one over it is refused, as a
 * request that can't be read
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(PostedBound::class)]
final class HtmlClientPostedSizesTest extends TestCase
{
    private const CONTEXT = '{"route":"home","states":{},"parameters":{}}';

    /**
     * Hidden values of a page posted back, each from bytes of the size it is read with, and
     * its name
     *
     * @return iterable<string, array{\Closure(string): array<string, mixed>, string}>
     */
    public static function namedHiddenValues(): iterable
    {
        // As Videotex: its size is that of the Videotex, not of its base64
        yield 'the screen' => [static fn(string $bytes) => ['screen' => base64_encode($bytes)], 'screen'];
        // Signed: the size of what is posted, signature included
        yield 'the input' => [static fn(string $bytes) => ['input' => self::signedOf(\strlen($bytes))], 'input'];
        yield 'the lines kept' => [static fn(string $bytes) => ['lines' => self::signedOf(\strlen($bytes))], 'lines'];
        // The lines all together, not each one
        yield 'the lines' => [
            static fn(string $bytes) => ['content' => [
                substr($bytes, offset: 1),
                substr($bytes, offset: 0, length: 1),
            ]],
            'content',
        ];
    }

    /**
     * Hidden values of a page posted back, each from bytes of the size it is read with
     *
     * @return iterable<string, array{\Closure(string): array<string, mixed>}>
     */
    public static function hiddenValues(): iterable
    {
        foreach (self::namedHiddenValues() as $case => [$hidden]) {
            yield $case => [$hidden];
        }
    }

    /**
     * @param \Closure(string): array<string, mixed> $hidden
     */
    #[DataProvider('hiddenValues')]
    public function testAHiddenValueOfTheBoundIsRead(\Closure $hidden): void
    {
        $request = HtmlClients::client()
            ->exchange(self::posting($hidden(str_repeat(' ', HtmlForm::MAX_POSTED_BYTES))), HtmlClients::SERVICE_URL)
            ->request();

        self::assertSame(FunctionKey::Send, $request->key);
        self::assertSame(self::CONTEXT, $request->context);
    }

    /**
     * @param \Closure(string): array<string, mixed> $hidden
     */
    #[DataProvider('namedHiddenValues')]
    public function testAHiddenValueOverTheBoundIsRefused(\Closure $hidden, string $name): void
    {
        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage("Posted {$name} over 32768 bytes: 32769");

        HtmlClients::client()->exchange(
            self::posting($hidden(str_repeat(' ', HtmlForm::MAX_POSTED_BYTES + 1))),
            HtmlClients::SERVICE_URL,
        );
    }

    public function testAContextOfTheBoundIsRead(): void
    {
        // The most bytes of a context a response holds: as many characters as it may have, of
        // 4 bytes each in UTF-8
        $context = str_repeat("\u{1F600}", GatewayResponse::MAX_CONTEXT_LENGTH);

        $request = HtmlClients::client()->exchange(self::postingContext($context), HtmlClients::SERVICE_URL)->request();

        self::assertSame($context, $request->context);
    }

    public function testAContextOverTheBoundIsRefused(): void
    {
        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted context over 256000 bytes: 256001');

        HtmlClients::client()->exchange(
            self::postingContext(str_repeat("\u{1F600}", GatewayResponse::MAX_CONTEXT_LENGTH) . ' '),
            HtmlClients::SERVICE_URL,
        );
    }

    public function testAPagePostedOverTheBoundGetsTheErrorOnABlankPageLoggedAsAWarning(): void
    {
        $router = Routers::showing(new Vdt('home'));
        $logger = new MemoryLogger();
        $service = new Service(
            new Sessions(new ContextSerializer($router), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $logger,
        );
        $posted = self::posting(['screen' => base64_encode(str_repeat('A', HtmlForm::MAX_POSTED_BYTES + 1))]);

        $html = (string) (new ServiceRunner($service, HtmlClients::client()))
            ->handle($posted)
            ->getBody();

        self::assertStringContainsString(
            (new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error),
            BrowserPages::shownLine($html, 0),
        );
        // Not drawn over the screen posted: a blank page
        self::assertStringNotContainsString('AAAA', BrowserPages::shownText($html));
        // Anyone can post one: not an error of the service
        self::assertSame([LogLevel::WARNING, 'Request refused'], [
            $logger->records[0][0] ?? null,
            $logger->records[0][1] ?? null,
        ]);
        self::assertInstanceOf(RefusedRequestException::class, $logger->records[0][2]['exception'] ?? null);
    }

    public function testAScreenIsRefusedBeforeItIsDecodedWhenItsBase64IsTooLong(): void
    {
        // The base64 of MAX_POSTED_BYTES, and one more character: not even decoded (it isn't
        // base64, which would be read as an empty screen)
        $encoded = str_repeat('A', \strlen(base64_encode(str_repeat(' ', HtmlForm::MAX_POSTED_BYTES))) + 1);

        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted screen over 43692 bytes: 43693');

        HtmlClients::client()->exchange(self::posting(['screen' => $encoded]), HtmlClients::SERVICE_URL);
    }

    public function testAScreenOfTheBoundInTextIsRead(): void
    {
        // A cell drawn by each byte: as many as the bound allows
        $request = HtmlClients::client()
            ->exchange(self::posting(['screen' => base64_encode(str_repeat(
                'A',
                HtmlForm::MAX_POSTED_BYTES,
            ))]), HtmlClients::SERVICE_URL)
            ->request();

        self::assertSame(FunctionKey::Send, $request->key);
    }

    /**
     * Screens of HtmlForm::MAX_POSTED_BYTES drawing more cells than the bound: each REP
     * repeating 63 times the character before it, each CAN clearing a row to its end
     *
     * @return iterable<string, array{string}>
     */
    public static function screensDrawingMore(): iterable
    {
        yield 'repetitions (REP)' => [substr(
            str_repeat("A\x12\x7F", HtmlForm::MAX_POSTED_BYTES),
            offset: 0,
            length: HtmlForm::MAX_POSTED_BYTES,
        )];
        yield 'clear lines (CAN)' => [str_repeat("\x18", HtmlForm::MAX_POSTED_BYTES)];
    }

    #[DataProvider('screensDrawingMore')]
    public function testAScreenDrawingMoreCellsThanTheBoundIsRefused(string $screen): void
    {
        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Videotex drawing over 32768 cells');

        HtmlClients::client()->exchange(self::posting(['screen' => base64_encode($screen)]), HtmlClients::SERVICE_URL);
    }

    public function testAScreenPast7BitsIsRefused(): void
    {
        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage(
            'Videotex is sent in 7 bits: 0xC1 at offset 1, which the gateway would send as ?',
        );

        HtmlClients::client()->exchange(self::posting(['screen' => base64_encode("A\xC1")]), HtmlClients::SERVICE_URL);
    }

    public function testAPageIsReadWithAsManyLinesAsAFormHasFields(): void
    {
        $fields = array_map(
            static fn(int $col) => new FormField("f{$col}", new Span(new Position(1, $col), 1)),
            range(1, InputForm::MAX_FIELDS),
        );
        $page = HtmlClients::page(
            new GatewayResponse(new Vdt(), self::CONTEXT, new FormCommand(new InputForm($fields))),
        );
        $lines = array_fill(0, InputForm::MAX_FIELDS, value: 'x');

        $request = HtmlClients::client()
            ->exchange(HttpRequests::posting('Mozilla/5.0', [], ['content' => $lines]
            + BrowserPages::posted($page, 'ENVOI')), HtmlClients::SERVICE_URL)
            ->request();

        self::assertSame($lines, $request->content);
    }

    public function testAPageWithMoreLinesIsRefused(): void
    {
        // Empty: the lines are bounded by their number too, not only by their bytes
        $lines = array_fill(0, InputForm::MAX_FIELDS + 1, value: '');

        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted 31 values of content, over 30');

        HtmlClients::client()->exchange(self::posting(['content' => $lines]), HtmlClients::SERVICE_URL);
    }

    /**
     * Envoi pressed on a page posted back with these hidden values, and its context
     *
     * @param array<string, mixed> $hidden
     */
    private static function posting(array $hidden): ServerRequestInterface
    {
        return HttpRequests::posting('Mozilla/5.0', [], ['key' => 'ENVOI', 'context' => self::CONTEXT]
        + $hidden
        + HtmlClients::signed(self::CONTEXT));
    }

    /**
     * Envoi pressed on a page posted back with that context, its input and lines sealed to it
     */
    private static function postingContext(string $context): ServerRequestInterface
    {
        return HttpRequests::posting('Mozilla/5.0', [], ['key' => 'ENVOI', 'context' => $context]
        + HtmlClients::signed($context));
    }

    /**
     * A value sealed as the page's (HtmlClients::seal()) to its context, of that many bytes once
     * sealed
     */
    private static function signedOf(int $bytes): string
    {
        $seal = HtmlClients::seal();

        return $seal->seal(str_repeat(' ', max(0, $bytes - \strlen($seal->seal('', self::CONTEXT)))), self::CONTEXT);
    }
}
