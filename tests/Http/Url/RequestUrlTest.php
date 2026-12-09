<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http\Url;

use MiniPaviService\Http\Url\IpRange;
use MiniPaviService\Http\Url\RequestOrigin;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\ServerParam;
use MiniPaviService\Http\Url\ServiceUrl;
use MiniPaviService\Http\Url\TrustedProxies;
use MiniPaviService\InvalidValueException;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(RequestUrl::class)]
#[CoversClass(RequestOrigin::class)]
#[CoversClass(ServerParam::class)]
#[CoversClass(ServiceUrl::class)]
#[CoversClass(TrustedProxies::class)]
#[CoversClass(IpRange::class)]
final class RequestUrlTest extends TestCase
{
    /**
     * A request with these server parameters, over those of /Svc/?code=1 on example.org
     *
     * @param array<string, string> $server
     */
    private static function request(array $server = []): ServerRequestInterface
    {
        $server += ['HTTP_HOST' => 'example.org', 'PHP_SELF' => '/Svc/index.php', 'REQUEST_URI' => '/Svc/?code=1'];
        $headers = array_key_exists('HTTP_X_FORWARDED_PROTO', $server)
            ? ['X-Forwarded-Proto' => $server['HTTP_X_FORWARDED_PROTO']]
            : [];

        return new ServerRequest('GET', '/Svc/?code=1', $headers, null, '1.1', $server);
    }

    public function testBuildsTheUrlsOfTheRequest(): void
    {
        $url = new RequestUrl(new RequestOrigin());

        self::assertSame('http://example.org/Svc/index.php', $url->script(self::request()));
        self::assertSame('http://example.org/Svc/?code=1', $url->current(self::request()));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function pathsAfterTheScript(): iterable
    {
        // As PHP's built-in server (php -S) gives a path it sends to the script
        yield 'a path after the script' => [
            ['PHP_SELF' => '/Svc/index.php/fonts/Minitel.ttf', 'PATH_INFO' => '/fonts/Minitel.ttf'],
            'http://example.org/Svc/index.php',
        ];
        yield 'none' => [['PATH_INFO' => ''], 'http://example.org/Svc/index.php'];
        // Not the end of PHP_SELF: kept
        yield 'another path' => [['PATH_INFO' => '/other'], 'http://example.org/Svc/index.php'];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('pathsAfterTheScript')]
    public function testTheScriptsUrlIsWithoutThePathAfterIt(array $server, string $script): void
    {
        self::assertSame($script, (new RequestUrl(new RequestOrigin()))->script(self::request($server)));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function schemes(): iterable
    {
        yield 'plain' => [[], 'http'];
        yield 'HTTPS on' => [['HTTPS' => 'on'], 'https'];
        yield 'HTTPS off' => [['HTTPS' => 'off'], 'http'];
        // Whatever its case (IIS sends "OFF" without TLS)
        yield 'HTTPS OFF' => [['HTTPS' => 'OFF'], 'http'];
        yield 'HTTPS 0' => [['HTTPS' => '0'], 'http'];
        yield 'port 443' => [['SERVER_PORT' => '443'], 'https'];
        yield 'port 8080' => [['SERVER_PORT' => '8080'], 'http'];
        // Headers any client can send: ignored without a trusted proxy
        yield 'X-Forwarded-Proto' => [['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '192.0.2.1'], 'http'];
        yield 'Front-End-Https' => [['HTTP_FRONT_END_HTTPS' => 'on'], 'http'];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('schemes')]
    public function testSchemeComesFromTheServer(array $server, string $scheme): void
    {
        self::assertSame(
            $scheme . '://example.org/Svc/index.php',
            (new RequestUrl(new RequestOrigin()))->script(self::request($server)),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function proxies(): iterable
    {
        yield 'listed IP' => ['10.0.0.5', '10.0.0.5', 'https'];
        yield 'other IP' => ['10.0.0.5', '10.0.0.6', 'http'];
        yield 'IPv4 range' => ['127.0.0.1, 10.0.0.0/8', '10.20.30.40', 'https'];
        yield 'outside the range' => ['10.0.0.0/8', '11.0.0.1', 'http'];
        yield 'IPv6' => ['::1', '::1', 'https'];
        yield 'IPv6 range' => ['fd00::/8', 'fd12:3456::1', 'https'];
        yield 'IPv6 address, IPv4 range' => ['10.0.0.0/8', '::1', 'http'];
        // A range of every IPv4 address doesn't take in IPv6 ones
        yield 'IPv6 address, every IPv4 address' => ['0.0.0.0/0', '::1', 'http'];
        yield 'every IPv4 address' => ['0.0.0.0/0', '203.0.113.9', 'https'];
        // An IPv4 address as a server listening on IPv4 and IPv6 gives it: its IPv4 address
        yield 'IPv4-mapped address, listed' => ['10.0.0.5', '::ffff:10.0.0.5', 'https'];
        yield 'IPv4-mapped address, in an IPv4 range' => ['10.0.0.0/8', '::ffff:10.20.30.40', 'https'];
        yield 'IPv4-mapped address, in hexadecimal' => ['10.0.0.0/8', '0:0:0:0:0:FFFF:a00:1', 'https'];
        yield 'IPv4-mapped address, outside the range' => ['10.0.0.0/8', '::ffff:11.0.0.1', 'http'];
        // Still an IPv6 address too
        yield 'IPv4-mapped address, in an IPv6 range' => ['::/0', '::ffff:10.0.0.1', 'https'];
        yield 'IPv4-mapped address, in an IPv4-mapped range' => ['::ffff:10.0.0.0/104', '::ffff:10.0.0.1', 'https'];
        // Other IPv6 addresses ending in an IPv4 one are not it: IPv4-compatible (deprecated),
        // NAT64, or with any other bit of the mapped prefix changed
        yield 'IPv4-compatible address' => ['10.0.0.0/8', '::10.0.0.1', 'http'];
        yield 'NAT64 address' => ['10.0.0.0/8', '64:ff9b::10.0.0.1', 'http'];
        yield 'IPv4-mapped prefix but one bit' => ['10.0.0.0/8', '::fffe:10.0.0.1', 'http'];
        yield 'IPv4-mapped prefix but its first bit' => ['10.0.0.0/8', '8000::ffff:10.0.0.1', 'http'];
        // A prefix ending inside a byte: 10.0.0.0 to 10.1.255.255
        yield 'in a /15' => ['10.0.0.0/15', '10.1.200.1', 'https'];
        yield 'outside a /15' => ['10.0.0.0/15', '10.2.0.1', 'http'];
        // Written with the bits after the prefix set: the same range
        yield 'in a /15 written from inside it' => ['10.1.0.0/15', '10.0.200.1', 'https'];
        yield 'a /32' => ['10.0.0.5/32', '10.0.0.5', 'https'];
        yield 'a /128' => ['::1/128', '::1', 'https'];
        yield 'empty entries' => [' , 10.0.0.5 ,', '10.0.0.5', 'https'];
        // E.g. a Unix socket: not trusted
        yield 'not an IP address' => ['10.0.0.0/8', 'unix:/run/php.sock', 'http'];
        // Taken by some systems' inet_pton() (macOS) as 10.0.0.1
        yield 'leading zeros' => ['10.0.0.0/8', '010.0.0.1', 'http'];
    }

    #[DataProvider('proxies')]
    public function testForwardedProtoComesOnlyFromTrustedProxies(string $trusted, string $remote, string $scheme): void
    {
        $request = self::request(['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_PROTO' => 'https']);

        self::assertSame(
            $scheme . '://example.org/Svc/index.php',
            (new RequestUrl(new RequestOrigin($trusted)))->script($request),
        );
    }

    public function testForwardedProtoIsReadWhateverItsCase(): void
    {
        $request = self::request(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'HTTPS']);

        self::assertSame(
            'https://example.org/Svc/index.php',
            (new RequestUrl(new RequestOrigin('10.0.0.5')))->script($request),
        );
    }

    public function testServiceUrlReplacesTheSchemeAndHost(): void
    {
        $request = self::request(['HTTP_HOST' => 'attacker.example', 'HTTP_X_FORWARDED_PROTO' => 'http']);
        $url = new RequestUrl(new ServiceUrl('https://minitel.example.org:8443/'));

        self::assertSame('https://minitel.example.org:8443/Svc/index.php', $url->script($request));
        self::assertSame('https://minitel.example.org:8443/Svc/?code=1', $url->current($request));
    }

    public function testServiceUrlSchemeIsLowercased(): void
    {
        self::assertSame(
            'https://minitel.example.org/Svc/index.php',
            (new RequestUrl(new ServiceUrl('HTTPS://minitel.example.org')))->script(self::request()),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidServiceUrls(): iterable
    {
        yield 'no scheme' => ['minitel.example.org'];
        yield 'other scheme' => ['ftp://minitel.example.org'];
        yield 'with a path' => ['https://minitel.example.org/Svc'];
        yield 'with a query' => ['https://minitel.example.org/?a=1'];
        yield 'with a fragment' => ['https://minitel.example.org/#top'];
        yield 'with credentials' => ['https://user:secret@minitel.example.org'];
        yield 'without host' => ['https:/minitel'];
        // parse_url() can't read it
        yield 'malformed' => ['http:///minitel.example.org'];
    }

    #[DataProvider('invalidServiceUrls')]
    public function testServiceUrlMustBeAnOrigin(string $serviceUrl): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('SERVICE_URL');

        new ServiceUrl($serviceUrl);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidProxies(): iterable
    {
        yield 'a host name' => ['proxy.local'];
        yield 'an IPv4 prefix too long' => ['10.0.0.0/33'];
        yield 'an IPv6 prefix too long' => ['fd00::/129'];
        yield 'a prefix not a number' => ['10.0.0.0/eight'];
        yield 'a negative prefix' => ['10.0.0.0/-1'];
        yield 'an empty prefix' => ['10.0.0.0/'];
        yield 'two prefixes' => ['10.0.0.0/8/16'];
        yield 'a malformed address' => ['10.0.0/8'];
        // Taken by some systems' inet_pton() (macOS), not by others (Linux)
        yield 'leading zeros' => ['010.0.0.1'];
        yield 'a zone index' => ['fe80::1%en0'];
    }

    #[DataProvider('invalidProxies')]
    public function testInvalidTrustedProxyIsRefused(string $proxy): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("TRUSTED_PROXIES: \"{$proxy}\" is not an IP address or range");

        new RequestOrigin("10.0.0.1, {$proxy}");
    }
}
