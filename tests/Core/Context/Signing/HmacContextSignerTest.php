<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Context\Signing;

use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Context\FixedClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HmacContextSigner::class)]
final class HmacContextSignerTest extends TestCase
{
    private const CONTEXT = '{"route":"directory","states":{},"parameters":{"directory":{"page":2}}}';

    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FixedClock();
    }

    public function testGivesBackTheContextItSigned(): void
    {
        $signer = new HmacContextSigner($this->clock, 'secret');

        self::assertSame(self::CONTEXT, $signer->verify($signer->sign(self::CONTEXT)));
    }

    public function testGivesBackAContextContainingTheSeparator(): void
    {
        $signer = new HmacContextSigner($this->clock, 'secret');
        $context = '{"route":"home","states":{},"parameters":{"home":{"price":"1.50","site":"a.b.c"}}}';

        self::assertSame($context, $signer->verify($signer->sign($context)));
    }

    public function testSignsWithAnUnpaddedBase64UrlSignatureAndTheExpiry(): void
    {
        // Signed at 1 800 000 000, expiring 4 hours later
        self::assertMatchesRegularExpression(
            '/^[A-Za-z0-9_-]{43}\.1800014400\.\{"route"/',
            (new HmacContextSigner($this->clock, 'secret'))->sign(self::CONTEXT),
        );
    }

    public function testGivesBackAnEmptyContext(): void
    {
        $signer = new HmacContextSigner($this->clock, 'secret');

        self::assertSame('', $signer->verify($signer->sign('')));
    }

    public function testGivesBackAContextUntilTheEndOfItsLifetime(): void
    {
        $signed = (new HmacContextSigner($this->clock, 'secret', lifetime: 60))->sign(self::CONTEXT);

        self::assertSame(
            self::CONTEXT,
            (new HmacContextSigner($this->clock->later(60), 'secret', lifetime: 60))->verify($signed),
        );
    }

    public function testRefusesAContextPastItsLifetime(): void
    {
        $signed = (new HmacContextSigner($this->clock, 'secret', lifetime: 60))->sign(self::CONTEXT);

        $this->expectException(ExpiredContextException::class);
        $this->expectExceptionMessage('Context expired on 2027-01-15 08:01:00 UTC');

        (new HmacContextSigner($this->clock->later(61), 'secret', lifetime: 60))->verify($signed);
    }

    public function testAContextLivesFourHoursByDefault(): void
    {
        $signed = (new HmacContextSigner($this->clock, 'secret'))->sign(self::CONTEXT);

        self::assertSame(
            self::CONTEXT,
            (new HmacContextSigner($this->clock->later(4 * 60 * 60), 'secret'))->verify($signed),
        );
        $this->expectException(ExpiredContextException::class);
        (new HmacContextSigner($this->clock->later((4 * 60 * 60) + 1), 'secret'))->verify($signed);
    }

    public function testTheLifetimeIsThatOfTheSignerSigningIt(): void
    {
        // Whatever the lifetime of the one verifying it, which may have changed since
        $signed = (new HmacContextSigner($this->clock, 'secret', lifetime: 60))->sign(self::CONTEXT);

        $this->expectException(ExpiredContextException::class);

        (new HmacContextSigner($this->clock->later(61), 'secret', lifetime: 3600))->verify($signed);
    }

    public function testAContextOfOneSecondLivesOneSecond(): void
    {
        $signed = (new HmacContextSigner($this->clock, 'secret', lifetime: 1))->sign(self::CONTEXT);

        self::assertSame(
            self::CONTEXT,
            (new HmacContextSigner($this->clock->later(1), 'secret', lifetime: 1))->verify($signed),
        );
    }

    public function testAContextLivesAYearAtMost(): void
    {
        $signed = (new HmacContextSigner($this->clock, 'secret', lifetime: 366 * 24 * 60 * 60))->sign(self::CONTEXT);

        $signer = new HmacContextSigner($this->clock->later(366 * 24 * 60 * 60), 'secret');
        self::assertSame(self::CONTEXT, $signer->verify($signed));
        $this->expectException(ExpiredContextException::class);
        (new HmacContextSigner($this->clock->later((366 * 24 * 60 * 60) + 1), 'secret'))->verify($signed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forged(): iterable
    {
        $signed = (new HmacContextSigner(new FixedClock(), 'secret'))->sign(self::CONTEXT);
        [$signature, $expiry] = explode('.', $signed, limit: 3);

        yield 'unsigned' => [self::CONTEXT];
        yield 'empty' => [''];
        // As signed before the expiry was
        yield 'without expiry' => [$signature . '.' . self::CONTEXT];
        yield 'with an expiry that is not a number' => [$signature . '.1800014400a.' . self::CONTEXT];
        yield 'with a negative expiry' => [$signature . '.-1.' . self::CONTEXT];
        yield 'other context' => [
            $signature . '.' . $expiry . '.' . str_replace('"page":2', replace: '"page":99999', subject: self::CONTEXT),
        ];
        yield 'later expiry' => [$signature . '.' . ((int) $expiry + 3600) . '.' . self::CONTEXT];
        yield 'other signature' => ['A' . substr($signed, offset: 1)];
        yield 'other key' => [(new HmacContextSigner(new FixedClock(), 'other'))->sign(self::CONTEXT)];
    }

    public function testRefusesAContextSignedBeforeTheExpiryWasAsForged(): void
    {
        // "<signature>.<context>", the signature of the context alone: its JSON split at its
        // own dot gives the signed text back, but no expiry
        $context = '{"route":"home","states":{},"parameters":{"home":{"price":"1.50"}}}';
        $signature = rtrim(
            strtr(base64_encode(hash_hmac('sha256', $context, key: 'secret', binary: true)), from: '+/', to: '-_'),
            characters: '=',
        );

        $this->expectException(ForgedContextException::class);
        $this->expectExceptionMessage('Context without expiry');

        (new HmacContextSigner($this->clock, 'secret'))->verify($signature . '.' . $context);
    }

    #[DataProvider('forged')]
    public function testRefusesAContextItDidNotSign(string $forged): void
    {
        $this->expectException(ForgedContextException::class);

        (new HmacContextSigner($this->clock, 'secret'))->verify($forged);
    }

    public function testRefusesAnEmptyKey(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('The key signing the context is empty');

        new HmacContextSigner($this->clock, '');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function lifetimesRefused(): iterable
    {
        yield 'none' => [0];
        yield 'negative' => [-60];
        yield 'over a year' => [HmacContextSigner::MAX_LIFETIME + 1];
        // Its expiry would overflow into a float
        yield 'the largest integer' => [PHP_INT_MAX];
    }

    #[DataProvider('lifetimesRefused')]
    public function testRefusesALifetimeUnderASecondOrOverAYear(int $lifetime): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "The context's lifetime is not between 1 second and a year (366 days): {$lifetime} s",
        );

        new HmacContextSigner($this->clock, 'secret', $lifetime);
    }
}
