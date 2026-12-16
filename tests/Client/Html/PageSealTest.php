<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\PageSeal;
use MiniPaviService\Client\Html\RefusedPageException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Http\ContextPageSigner;
use MiniPaviService\Tests\Support\Context\FixedClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A value of the page sealed to its context: read back with that context only
 */
#[CoversClass(PageSeal::class)]
final class PageSealTest extends TestCase
{
    private const CONTEXT = '{"route":"home"}';

    // With a dot of its own, as the separator
    private const INPUT = '{"fields":[{"row":5,"col":1,"length":5,"text":"a.b"}],"validWith":["ENVOI"]}';

    private ContextPageSigner $signer;

    protected function setUp(): void
    {
        $this->signer = new ContextPageSigner(new HmacContextSigner(new FixedClock(), 'secret'));
    }

    public function testAValueSealedIsReadBackWithItsContext(): void
    {
        $seal = new PageSeal($this->signer);

        self::assertSame(self::INPUT, $seal->open($seal->seal(self::INPUT, self::CONTEXT), self::CONTEXT));
    }

    public function testAnEmptyValueSealedIsReadBackWithItsContext(): void
    {
        $seal = new PageSeal($this->signer);

        self::assertSame('', $seal->open($seal->seal('', context: ''), context: ''));
    }

    public function testAValueSealedToAnotherContextIsRefused(): void
    {
        $seal = new PageSeal($this->signer);

        $this->expectException(RefusedPageException::class);
        $this->expectExceptionMessage('Posted a value of the page signed for another context');

        $seal->open($seal->seal(self::INPUT, '{"route":"other"}'), self::CONTEXT);
    }

    public function testAValueSignedWithoutItsContextIsRefused(): void
    {
        $this->expectException(RefusedPageException::class);

        (new PageSeal($this->signer))->open($this->signer->sign(self::INPUT), self::CONTEXT);
    }

    public function testAValueSignedWithoutSeparatorIsRefused(): void
    {
        $this->expectException(RefusedPageException::class);

        (new PageSeal($this->signer))->open($this->signer->sign(hash('sha256', self::CONTEXT)), self::CONTEXT);
    }

    public function testAValueTheSignerDidntSignIsRefused(): void
    {
        $this->expectException(ForgedContextException::class);

        (new PageSeal($this->signer))->open(hash('sha256', self::CONTEXT) . '.' . self::INPUT, self::CONTEXT);
    }
}
