<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Http\ContextPageSigner;
use MiniPaviService\Tests\Support\Context\FixedClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the web client's page posts back signed with the service's context signer: read back
 * as it was signed, and refused when the browser changed it, signed it with another key, sent
 * a context instead, or sent it past its lifetime
 */
#[CoversClass(ContextPageSigner::class)]
final class ContextPageSignerTest extends TestCase
{
    private const INPUT = '{"fields":[{"row":5,"col":1,"length":5}],"validWith":["ENVOI"]}';

    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FixedClock();
    }

    public function testAValueSignedIsReadBack(): void
    {
        $signer = $this->signer('secret');

        self::assertSame(self::INPUT, $signer->verify($signer->sign(self::INPUT)));
    }

    public function testAnEmptyValueSignedIsReadBack(): void
    {
        $signer = $this->signer('secret');

        self::assertSame('', $signer->verify($signer->sign('')));
    }

    public function testAValueChangedIsRefused(): void
    {
        $signer = $this->signer('secret');
        $signed = str_replace('"length":5', replace: '"length":200', subject: $signer->sign(self::INPUT));

        $this->expectException(ForgedContextException::class);

        $signer->verify($signed);
    }

    public function testAValueSignedWithAnotherKeyIsRefused(): void
    {
        $this->expectException(ForgedContextException::class);

        $this->signer('secret')->verify($this->signer('other')->sign(self::INPUT));
    }

    public function testAValueNotSignedIsRefused(): void
    {
        $this->expectException(ForgedContextException::class);

        $this->signer('secret')->verify(self::INPUT);
    }

    public function testAContextSignedByTheServiceIsRefused(): void
    {
        // Signed with the same key, but as a context, not as a value of the page
        $context = (new HmacContextSigner($this->clock, 'secret'))->sign(self::INPUT);

        $this->expectException(ForgedContextException::class);
        $this->expectExceptionMessage('Value of the page without its prefix');

        $this->signer('secret')->verify($context);
    }

    public function testAValueSignedIsntAContext(): void
    {
        $signed = $this->signer('secret')->sign(self::INPUT);

        self::assertNotSame(self::INPUT, (new HmacContextSigner($this->clock, 'secret'))->verify($signed));
    }

    public function testAValuePastTheLifetimeOfTheContextIsRefused(): void
    {
        $signed = $this->signer('secret')->sign(self::INPUT);
        $later = new ContextPageSigner(new HmacContextSigner($this->clock->later(61), 'secret', lifetime: 60));

        $this->expectException(ExpiredContextException::class);

        $later->verify($signed);
    }

    public function testWithAnUnsignedContextAValueIsReadAsItIsPostedWithItsPrefix(): void
    {
        // The browser can change it then, as it can change the context
        $signer = new ContextPageSigner(new UnsignedContext());

        self::assertSame(self::INPUT, $signer->verify('page:' . self::INPUT));
    }

    public function testWithAnUnsignedContextAValueWithoutItsPrefixIsRefused(): void
    {
        $this->expectException(ForgedContextException::class);

        (new ContextPageSigner(new UnsignedContext()))->verify(self::INPUT);
    }

    private function signer(string $key): ContextPageSigner
    {
        return new ContextPageSigner(new HmacContextSigner($this->clock, $key, lifetime: 60));
    }
}
