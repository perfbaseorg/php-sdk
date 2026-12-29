<?php

namespace Perfbase\SDK\Utils;

/**
 * Says whether a piece of a URL (a path segment or a query value) looks secret
 * or personal. The extension implements the same rule in Rust, so change both
 * together. All matching is byte-wise and ASCII; no locale or Unicode rules.
 *
 * DECODE
 *   s = the segment, percent-decoded (`%XX` only, `+` stays `+`), then decoded
 *   once more (double encoding). An empty s is never secret.
 *
 * looksSecret(segment) is true when ANY of these holds for s:
 *
 *   1. E-mail address anywhere: one byte that is not whitespace, `@` or `/`,
 *      then `@`, then one or more labels `[A-Za-z0-9-]+.`, then `[A-Za-z]{2,}`.
 *      Not an e-mail when the text after `@` starts with digits then `x` then
 *      `.` or `-` (`logo@2x.png`), or with `digits.digits`, optionally after
 *      `v` (`react@18.2.0.min.js`).
 *   2. UUID anywhere: hex 8-4-4-4-12, any case.
 *   3. JWT anywhere: `eyJ[A-Za-z0-9_-]*\.[A-Za-z0-9_-]+\.`
 *   4. A long number written with separators: the whole of s is `+` (optional)
 *      then only digits, space, `(`, `)`, `.`, `-`, and holds 12 or more
 *      digits. Except a dotted version (`v?N.N[.N...]`) and text starting with
 *      a date `YYYY-MM-DD` (year 19xx or 20xx) not followed by a digit.
 *   5. Any chunk is secret. A chunk is a maximal run of `[A-Za-z0-9]`. It is
 *      secret when:
 *        a. it holds 12 or more digits in a row; or
 *        b. it is 16 or more characters, all hexadecimal; or
 *        c. it is random (below).
 *   6. A token broken up by `-` and `_`: s with every `-` and `_` removed is
 *      only `[A-Za-z0-9]`, is 20 or more long, holds a lower case letter, an
 *      upper case letter and a digit, and 2 x pieces > length.
 *
 * PIECES of a string are the non-overlapping matches, left to right, of
 *   `[A-Z]?[a-z]+ | [A-Z]+(?![a-z]) | [0-9]+`
 *   (`iPhone15ProMax` is i, Phone, 15, Pro, Max: 5 pieces.)
 *
 * RANDOM chunk (length 10 or more):
 *   - has a letter and a digit, and 2 x pieces > length; or
 *   - has a letter and a digit, length 16 or more, and the text changes between
 *     letter and digit 6 or more times; or
 *   - has a lower and an upper case letter, length 16 or more, and
 *     2 x pieces > length.
 *
 * STRICTER RULE after a trigger word (looksSecretAfter): the segment before this
 * one, decoded as above, lower-cased and split on every byte outside `[a-z0-9]`,
 * holds one of TRIGGER_WORDS. Then s is also secret when it is 8 or more bytes
 * long and holds a digit, or holds both a lower and an upper case letter.
 */
class SecretDetector
{
    public const TRIGGER_WORDS = [
        'activate',
        'activation',
        'confirm',
        'confirmation',
        'invitation',
        'invitations',
        'invite',
        'invites',
        'magic',
        'reset',
        'share',
        'shared',
        'token',
        'tokens',
        'unsubscribe',
        'verification',
        'verify',
    ];

    /**
     * Whether a segment looks secret, wherever it stands.
     */
    public static function looksSecret(string $segment): bool
    {
        $value = self::decode($segment);
        if ($value === '') {
            return false;
        }

        return self::isEmail($value)
            || self::isUuid($value)
            || self::isJwt($value)
            || self::isLongNumber($value)
            || self::hasSecretChunk($value)
            || self::isBrokenUpToken($value);
    }

    /**
     * Whether a segment looks secret, given the path segment just before it.
     */
    public static function looksSecretAfter(string $segment, string $previousSegment): bool
    {
        if (self::looksSecret($segment)) {
            return true;
        }

        $words = preg_split('/[^a-z0-9]+/', strtolower(self::decode($previousSegment)), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || array_intersect($words, self::TRIGGER_WORDS) === []) {
            return false;
        }

        $value = self::decode($segment);

        return strlen($value) >= 8
            && (preg_match('/[0-9]/', $value) === 1
                || (preg_match('/[a-z]/', $value) === 1 && preg_match('/[A-Z]/', $value) === 1));
    }

    private static function decode(string $segment): string
    {
        return rawurldecode(rawurldecode($segment));
    }

    private static function isEmail(string $value): bool
    {
        return strpos($value, '@') !== false && preg_match(
            '/[^\s@\/]@(?![0-9]+x[.\-]|v?[0-9]+\.[0-9]+)(?:[A-Za-z0-9\-]+\.)+[A-Za-z]{2,}/',
            $value
        ) === 1;
    }

    private static function isUuid(string $value): bool
    {
        return preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $value) === 1;
    }

    private static function isJwt(string $value): bool
    {
        return strpos($value, 'eyJ') !== false
            && preg_match('/eyJ[A-Za-z0-9_\-]*\.[A-Za-z0-9_\-]+\./', $value) === 1;
    }

    private static function isLongNumber(string $value): bool
    {
        if (preg_match('/^\+?[0-9 ().\-]+$/D', $value) !== 1) {
            return false;
        }

        if (preg_match_all('/[0-9]/', $value) < 12) {
            return false;
        }

        return preg_match('/^v?[0-9]+(?:\.[0-9]+)+$/D', $value) !== 1
            && preg_match('/^(?:19|20)[0-9]{2}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12][0-9]|3[01])(?![0-9])/', $value) !== 1;
    }

    private static function hasSecretChunk(string $value): bool
    {
        $chunks = preg_split('/[^A-Za-z0-9]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($chunks === false) {
            return true;
        }

        foreach ($chunks as $chunk) {
            $chunk = (string) $chunk;
            if (preg_match('/[0-9]{12}/', $chunk) === 1
                || preg_match('/^[0-9A-Fa-f]{16,}$/D', $chunk) === 1
                || self::isRandom($chunk)
            ) {
                return true;
            }
        }

        return false;
    }

    private static function isRandom(string $chunk): bool
    {
        $length = strlen($chunk);
        if ($length < 10) {
            return false;
        }

        $hasDigit = preg_match('/[0-9]/', $chunk) === 1;
        $hasLetter = preg_match('/[A-Za-z]/', $chunk) === 1;
        $mixedCase = preg_match('/[a-z]/', $chunk) === 1 && preg_match('/[A-Z]/', $chunk) === 1;
        $choppy = 2 * self::countPieces($chunk) > $length;

        if ($hasDigit && $hasLetter) {
            if ($choppy) {
                return true;
            }

            if ($length >= 16 && preg_match_all('/(?<=[0-9])(?=[A-Za-z])|(?<=[A-Za-z])(?=[0-9])/', $chunk) >= 6) {
                return true;
            }
        }

        return $mixedCase && $length >= 16 && $choppy;
    }

    private static function isBrokenUpToken(string $value): bool
    {
        $joined = str_replace(['-', '_'], '', $value);

        return strlen($joined) >= 20
            && preg_match('/^[A-Za-z0-9]+$/D', $joined) === 1
            && preg_match('/[a-z]/', $joined) === 1
            && preg_match('/[A-Z]/', $joined) === 1
            && preg_match('/[0-9]/', $joined) === 1
            && 2 * self::countPieces($joined) > strlen($joined);
    }

    private static function countPieces(string $value): int
    {
        return (int) preg_match_all('/[A-Z]?[a-z]+|[A-Z]+(?![a-z])|[0-9]+/', $value);
    }
}
