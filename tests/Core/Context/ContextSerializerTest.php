<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Context;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Parameters\Values;
use MiniPaviService\Core\Context\Context;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\KeptRoute;
use MiniPaviService\Core\Context\SerializedContext;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Context\UnreadableContextException;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Routing\UnknownRouteException;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Service\FromParameters;
use MiniPaviService\Tests\Support\Service\QueryParameters;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Tests\Support\Service\SearchState;
use MiniPaviService\Tests\Support\Service\StepState;
use MiniPaviService\Tests\Support\Service\YearParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageParameters::class)]
#[CoversClass(ContextSerializer::class)]
#[CoversClass(SerializedContext::class)]
#[CoversClass(KeptRoute::class)]
final class ContextSerializerTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = Routers::forContexts();
    }

    public function testSurvivesSerializationTyped(): void
    {
        $context = new Context($this->router, 'search', [
            'home' => $this->router->route('home')->restore('read-input', new Values(['page' => 2])),
        ]);
        $context->keep(SearchState::ReadQuery, new PageParameters(5));

        $restored = $this->serializer()->unserialize($this->serializer()->serialize($context));

        self::assertSame('search', $restored->route());
        self::assertSame(SearchState::ReadQuery, $restored->state());
        self::assertEquals(new PageParameters(5), $restored->parameters());
        // The other route's too, typed by its controller
        self::assertEquals(new KeptRoute(ControllerState::ReadInput, new PageParameters(2)), $restored->kept()['home']);
    }

    public function testAStateBackedByANumberSurvivesSerialization(): void
    {
        $context = new Context($this->router, 'steps');
        $context->keep(StepState::Second, new NoParameters());

        self::assertSame(
            StepState::Second,
            $this->serializer()->unserialize($this->serializer()->serialize($context))->state(),
        );
    }

    public function testTheStateOfARouteNamedByANumberSurvivesSerialization(): void
    {
        // JSON gives the name back as a number: the route is still found
        $context = new Context($this->router, '1');
        $context->keep(StepState::Second, new NoParameters());

        self::assertSame(
            StepState::Second,
            $this->serializer()->unserialize($this->serializer()->serialize($context))->state(),
        );
    }

    public function testParametersNamedByNumbersSurviveSerialization(): void
    {
        // JSON gives the name back as a number: the parameter is still found
        $context = new Context($this->router, 'years');
        $context->keep(null, new YearParameters(2024, 'x'));

        self::assertEquals(
            new YearParameters(2024, 'x'),
            $this->serializer()->unserialize($this->serializer()->serialize($context))->parameters(),
        );
    }

    public function testParametersSurviveSerializationAsTheyAre(): void
    {
        $context = new Context($this->router, 'origin');
        $context->keep(ControllerState::ReadInput, new FromParameters('café/thé "1"'));

        self::assertEquals(
            new FromParameters('café/thé "1"'),
            $this->serializer()->unserialize($this->serializer()->serialize($context))->parameters(),
        );
    }

    public function testSerializesWhatIsKeptAsObjectsEvenEmpty(): void
    {
        $context = new Context($this->router, 'menu');

        self::assertSame('{"route":"menu","states":{},"parameters":{}}', $this->serializer()->serialize($context));
        $context->keep(ControllerState::ReadInput, new NoParameters());
        self::assertSame(
            '{"route":"menu","states":{"menu":"read-input"},"parameters":{"menu":{}}}',
            $this->serializer()->serialize($context),
        );
    }

    public function testSerializesTextAsItIs(): void
    {
        $context = new Context($this->router, 'origin');
        $context->keep(ControllerState::ReadInput, new FromParameters('café/thé'));

        // Neither é nor \/: the context goes to the gateway, the shorter the better
        self::assertStringContainsString('"from":"café/thé"', $this->serializer()->serialize($context));
    }

    public function testEveryParameterSurvivesSerialization(): void
    {
        $context = new Context($this->router, 'results');
        $context->keep(null, new QueryParameters('minitel', 3));

        self::assertEquals(
            new QueryParameters('minitel', 3),
            $this->serializer()->unserialize($this->serializer()->serialize($context))->parameters(),
        );
    }

    public function testAParameterTheControllerDoesntReadDoesntHideTheOthers(): void
    {
        $context = $this->serializer()->unserialize((string) json_encode([
            'route' => 'results',
            'parameters' => ['results' => [0 => 'not read', 'query' => 'minitel', 'page' => 3]],
        ]));

        self::assertEquals(new QueryParameters('minitel', 3), $context->parameters());
    }

    public function testParametersThatAreNotJsonCannotBeSerialized(): void
    {
        $context = new Context($this->router, 'origin');
        $context->keep(null, new FromParameters("\xE9t\xE9"));

        try {
            $this->serializer()->serialize($context);
        } catch (InvalidValueException $e) {
            self::assertSame(
                'Cannot serialize context: Malformed UTF-8 characters, possibly incorrectly encoded',
                $e->getMessage(),
            );
            // For the log: what JSON failed on
            self::assertInstanceOf(\JsonException::class, $e->getPrevious());

            return;
        }
        self::fail('Parameters that are not JSON were serialized');
    }

    public function testUnserializeWithoutRouteStartsAtTheDefaultRoute(): void
    {
        $context = $this->serializer()->unserialize('{"states":{"menu":"read-input"}}');

        self::assertSame('home', $context->route());
        self::assertSame(ControllerState::Init, $context->state());
    }

    public function testUnserializeRefusesARouteTheRouterDoesntHave(): void
    {
        // E.g. removed in a new version of the service
        try {
            $this->serializer()->unserialize('{"route":"removed","states":{"home":"read-input"}}');
            self::fail('A context at an unknown route was read');
        } catch (UnknownRouteException $e) {
            self::assertSame('removed', $e->route);
            // Not taken for a context that can't be read (\RuntimeException)
            self::assertNotInstanceOf(\RuntimeException::class, $e);
        }
    }

    public function testUnserializeTypesWhatWasKeptOrFallsBack(): void
    {
        $context = $this->serializer()->unserialize((string) json_encode([
            'route' => 'home',
            'states' => [
                'home' => 'read-input',
                'search' => 'removed state',
                3 => 'display',
                'menu' => ['not a state'],
                'removed' => 'display',
            ],
            'parameters' => [
                'home' => ['page' => '2', 0 => 'no name'],
                'search' => ['page' => -1],
                'origin' => ['from' => 12],
                'menu' => 'not parameters',
            ],
        ]));

        self::assertSame(ControllerState::ReadInput, $context->state());
        self::assertEquals(new PageParameters(2), $context->parameters());
        $kept = $context->kept();
        // A state its enum doesn't have, invalid parameters: its controller's initial state
        // (of its enum), and its parameters' defaults (of its class)
        self::assertSame(SearchState::Init, $kept['search']->state);
        self::assertEquals(new PageParameters(), $kept['search']->parameters);
        self::assertSame(ControllerState::Init, $kept['menu']->state);
        // A value of another type, coerced when safe
        self::assertEquals(new FromParameters('12'), $kept['origin']->parameters);
        // Routes the router doesn't have are dropped
        self::assertStringNotContainsString('removed', $this->serializer()->serialize($context));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notContexts(): iterable
    {
        yield 'text' => ['not a context', 'Cannot unserialize context: Syntax error'];
        yield 'JSON scalar' => ['123', 'Cannot unserialize context: not a JSON object'];
        yield 'truncated JSON' => ['{"route":', 'Cannot unserialize context: Syntax error'];
        // PHP's serialize(), the format used before JSON
        yield 'PHP serialized context' => [
            serialize(['route' => 'home', 'states' => [], 'parameters' => []]),
            'Cannot unserialize context: Syntax error',
        ];
    }

    #[DataProvider('notContexts')]
    public function testUnserializeRejectsWhatIsNotAContext(string $serialized, string $error): void
    {
        self::assertSame($error, $this->unserializeError($serialized)->getMessage());
    }

    public function testUnserializeKeepsTheJsonError(): void
    {
        // For the log: what JSON failed on
        self::assertInstanceOf(\JsonException::class, $this->unserializeError('{"route":')->getPrevious());
    }

    public function testSignsTheContextItSendsAndChecksTheOneGivenBack(): void
    {
        $signing = new ContextSerializer($this->router, new HmacContextSigner(new SystemClock(), 'secret'));
        $context = new Context($this->router, 'home');
        $context->keep(ControllerState::ReadInput, new PageParameters(2));

        $restored = $signing->unserialize($signing->serialize($context));

        self::assertEquals(new PageParameters(2), $restored->parameters());
    }

    public function testSerializesANewSessionSignedAtTheDefaultRouteKeepingNothing(): void
    {
        $signer = new HmacContextSigner(new SystemClock(), 'secret');
        $signing = new ContextSerializer($this->router, $signer);

        $serialized = $signing->serializeNewSession();

        self::assertSame('{"route":"home","states":{},"parameters":{}}', $signer->verify($serialized));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forgedContexts(): iterable
    {
        $json = '{"route":"search","states":{},"parameters":{}}';

        yield 'unsigned' => [$json];
        yield 'signed with another key' => [(new HmacContextSigner(new SystemClock(), 'other'))->sign($json)];
    }

    #[DataProvider('forgedContexts')]
    public function testRefusesAContextItDidntSign(string $forged): void
    {
        $this->expectException(ForgedContextException::class);

        (new ContextSerializer($this->router, new HmacContextSigner(new SystemClock(), 'secret')))->unserialize(
            $forged,
        );
    }

    private function serializer(): ContextSerializer
    {
        return new ContextSerializer($this->router);
    }

    /**
     * Error unserializing what isn't a context
     */
    private function unserializeError(string $serialized): UnreadableContextException
    {
        try {
            $this->serializer()->unserialize($serialized);
        } catch (UnreadableContextException $e) {
            return $e;
        }

        self::fail('Not a context, unserialized');
    }
}
