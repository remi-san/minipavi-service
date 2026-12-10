<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Testing;

use MiniPaviService\Testing\ErrorRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(ErrorRecorder::class)]
final class ErrorRecorderTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function errorLevels(): iterable
    {
        yield 'error' => [LogLevel::ERROR];
        yield 'critical' => [LogLevel::CRITICAL];
        yield 'alert' => [LogLevel::ALERT];
        yield 'emergency' => [LogLevel::EMERGENCY];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherLevels(): iterable
    {
        yield 'warning' => [LogLevel::WARNING];
        yield 'notice' => [LogLevel::NOTICE];
        yield 'info' => [LogLevel::INFO];
        yield 'debug' => [LogLevel::DEBUG];
    }

    #[DataProvider('errorLevels')]
    public function testRecordsTheExceptionOfAnError(string $level): void
    {
        $recorder = new ErrorRecorder();
        $exception = new \DomainException('Failing');

        $recorder->log($level, 'Error serving the request', ['exception' => $exception]);

        self::assertSame([$exception], $recorder->takeErrors());
    }

    #[DataProvider('otherLevels')]
    public function testIgnoresWhatIsntAnError(string $level): void
    {
        $recorder = new ErrorRecorder();

        $recorder->log($level, 'Not signed', ['exception' => new \DomainException('Failing')]);

        self::assertSame([], $recorder->takeErrors());
    }

    public function testRecordsAnErrorWithoutExceptionByItsMessage(): void
    {
        $recorder = new ErrorRecorder();

        $recorder->error('Something failed', ['exception' => 'not an exception']);

        $errors = $recorder->takeErrors();
        self::assertCount(1, $errors);
        self::assertInstanceOf(\RuntimeException::class, $errors[0]);
        self::assertSame('Logged without an exception: Something failed', $errors[0]->getMessage());
    }

    public function testGivesTheErrorsInTheirOrderOnce(): void
    {
        $recorder = new ErrorRecorder();
        $first = new \DomainException('First');
        $second = new \LogicException('Second');

        $recorder->error('Error serving the request', ['exception' => $first]);
        $recorder->critical('Cannot respond to the error', ['exception' => $second]);

        self::assertSame([$first, $second], $recorder->takeErrors());
        self::assertSame([], $recorder->takeErrors());
    }
}
