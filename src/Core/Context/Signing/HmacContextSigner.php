<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

use MiniPaviService\InvalidValueException;
use Psr\Clock\ClockInterface;

/**
 * Signs the context, with its expiry, with an HMAC-SHA256 of a secret key:
 * "<signature>.<expiry>.<context>", the signature (of "<expiry>.<context>") in unpadded
 * base64url (43 characters), the expiry in seconds since the Unix epoch. Only who has the key
 * can sign a context: keep it out of the repository (e.g. in the environment, CONTEXT_SECRET).
 * Give each service its own key: only the context is signed, so two services signing with the
 * same key accept each other's contexts (a name of the service mixed in would be as much
 * configuration as a key of its own, and protect no more).
 * Changing it makes the contexts of sessions in progress forged (ForgedContextException): the
 * next function key of their users gets Service's error response (logged as a warning,
 * FrameworkMessage::Error on line 0), and the one after it runs the default route.
 *
 * The context can't be changed without the key, but it isn't encrypted (anyone can read it),
 * and a context it signed verifies again, whoever sends it, until its expiry: it can be
 * replayed within its lifetime (see ContextSigner). Past it, it is refused
 * (ExpiredContextException), with the same error response. Each response signs its context
 * again, with a new expiry: the lifetime bounds the time between two requests of a session,
 * and how long a context can be sent again, not the session's length.
 */
final readonly class HmacContextSigner implements ContextSigner
{
    /**
     * The lifetime of a context by default, in seconds: 4 hours. The gateway disconnects a
     * Minitel left idle long before (MiniPavi's inactivity timeout, 600 s on the local stack),
     * so this is for the browser's client, which has none: a page left open for a meeting or
     * a meal still responds, while a context taken from a session can't be sent again the next
     * day
     */
    public const LIFETIME = 4 * 60 * 60;

    /**
     * The longest lifetime of a context, in seconds: a year (of 366 days), so that its expiry
     * stays an integer (a longer one could overflow it into a float)
     */
    public const MAX_LIFETIME = 366 * 24 * 60 * 60;

    /**
     * The shortest key that is hard to guess, in bytes: that of SHA-256's output, 32 (RFC 2104
     * recommends a key at least as long as the hash's output). A shorter one is accepted, but
     * anyone holding one signed context can try keys offline until one signs it, then sign
     * any context
     */
    public const MIN_KEY_LENGTH = 32;

    private const ALGORITHM = 'sha256';

    private const SEPARATOR = '.';

    /**
     * @param ClockInterface $clock the time a context is signed and verified at (SystemClock)
     * @param string $key secret key, MIN_KEY_LENGTH bytes or more, e.g. 32 random bytes
     *                    (`openssl rand -base64 32`)
     * @param int $lifetime seconds a context it signs is valid for, from 1 to MAX_LIFETIME
     *
     * @throws InvalidValueException for an empty key, or a lifetime under a second or over
     *                               MAX_LIFETIME
     */
    public function __construct(
        private ClockInterface $clock,
        #[\SensitiveParameter]
        private string $key,
        private int $lifetime = self::LIFETIME,
    ) {
        if ($key === '') {
            throw new InvalidValueException('The key signing the context is empty');
        }
        if ($lifetime < 1 || $lifetime > self::MAX_LIFETIME) {
            throw new InvalidValueException(
                "The context's lifetime is not between 1 and " . self::MAX_LIFETIME . " seconds: {$lifetime}",
            );
        }
    }

    public function sign(string $context): string
    {
        $signed = ($this->now() + $this->lifetime) . self::SEPARATOR . $context;

        return $this->signature($signed) . self::SEPARATOR . $signed;
    }

    /**
     * @throws ExpiredContextException if it is past its expiry
     */
    public function verify(string $signed): string
    {
        $parts = explode(self::SEPARATOR, $signed, limit: 3);
        if (\count($parts) !== 3) {
            throw new ForgedContextException('Context without signature');
        }
        [$signature, $expiry, $context] = $parts;
        // Checked before the signature, as it only reads the format: e.g. a context signed
        // before the expiry was, its JSON split at a dot of its own
        if (!ctype_digit($expiry)) {
            throw new ForgedContextException('Context without expiry');
        }
        if (!hash_equals($this->signature($expiry . self::SEPARATOR . $context), $signature)) {
            throw new ForgedContextException('Context with a wrong signature');
        }
        // Signed: the expiry is the number sign() wrote, an integer (MAX_LIFETIME)
        $expires = (int) $expiry;
        if ($expires < $this->now()) {
            throw new ExpiredContextException('Context expired on ' . gmdate('Y-m-d H:i:s', $expires) . ' UTC');
        }

        return $context;
    }

    /**
     * The time, in seconds since the Unix epoch
     */
    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function signature(string $signed): string
    {
        return rtrim(
            strtr(base64_encode(hash_hmac(self::ALGORITHM, $signed, $this->key, binary: true)), from: '+/', to: '-_'),
            characters: '=',
        );
    }
}
