<?php

namespace Perfbase\SDK\Tests\Utils;

use Perfbase\SDK\Tests\BaseTest;
use Perfbase\SDK\Utils\SecretDetector;

/**
 * The table is shared behaviour with the extension's Rust implementation.
 *
 * @coversDefaultClass \Perfbase\SDK\Utils\SecretDetector
 */
class SecretDetectorTest extends BaseTest
{
    /**
     * @covers ::looksSecret
     * @dataProvider secretProvider
     */
    public function testHidesSecrets(string $segment): void
    {
        $this->assertTrue(SecretDetector::looksSecret($segment), "$segment should be hidden");
    }

    /**
     * @return array<string, array{string}>
     */
    public function secretProvider(): array
    {
        return self::cases([
            // UUIDs
            '550e8400-e29b-41d4-a716-446655440000',
            '550E8400-E29B-41D4-A716-446655440000',
            'invoice-550e8400-e29b-41d4-a716-446655440000.pdf',
            // hex of 16+
            'deadbeefcafe1234',
            '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b',
            'D41D8CD98F00B204E9800998ECF8427E',
            'avatar-9f86d081884c7d65.png',
            // JWT
            'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjMifQ.dQw4w9WgXcQ',
            'eyJhbGciOiJub25lIn0.eyJhIjoxfQ.',
            // e-mail, also encoded
            'jane@example.test',
            'jane.doe+news@mail.example.co.uk',
            'jane%40example.test',
            'jane%2540example.test',
            'user@163.com',
            // long mixed random strings
            '8f3kQ9xLmP2vN7',
            'k3j9d8f7g6h5',
            'kj3hd9qmz2',
            'a8Kd9LmQ2xZr',
            '51H8xQ2eZvKYlo2C',
            'sk_live_51H8xQ2eZvKYlo2C',
            'xq7m2k9d4hf8s3j6b1n5v0c2z8',
            'qJtRmXzKpLwNbVcYhGdF',
            'Xy7-kQ9_LmP2-vN7aZ4-tR1xW',
            'c2VjcmV0OjEyMzQ1Njc4OTA=',
            // numbers of 12+ digits
            '123456789012',
            '4111111111111111',
            '4111-1111-1111-1111',
            '4111%201111%201111%201111',
            '+66812345678901',
            '%2B66%2081%20234%205678%2090',
            '+1-202-555-014-399',
            '1703845230123',
            'order4111111111111111',
        ]);
    }

    /**
     * @covers ::looksSecret
     * @dataProvider harmlessProvider
     */
    public function testKeepsOrdinarySegments(string $segment): void
    {
        $this->assertFalse(SecretDetector::looksSecret($segment), "$segment should stay");
    }

    /**
     * @return array<string, array{string}>
     */
    public function harmlessProvider(): array
    {
        return self::cases([
            '', 'users', '123', 'blog', 'how-to-install-php-8', 'api', 'v2', 'order-items', '2026', '12', '29',
            '2026-12-29', 'product', 'iphone-15-pro-max-256gb', 'assets', 'app.js', 'app-BxY7k2Qf.js',
            'jquery-3.7.1.min.js', '8.5.8', 'v1.10.0', '126.0.6478.12345', '192.168.100.200',
            'en', 'en-US', 'pt_BR', 'zh-Hant-TW', 'index.php', 'wp-admin', 'admin-ajax.php',
            'password-reset', 'unsubscribe', 'getElementsByTagName', 'iPhone15ProMax256GB', 'MacBookPro14M3',
            'base64Encode', 'utf8mb4_unicode_ci', 'OAuth2Callback', 'ArticleAboutPHP8AndMySQL8',
            'Article-About-PHP-8-And-MySQL-8', 'windows10x64build19045', 'UserProfileSettingsController',
            '12345678901', '%E0%B8%AA%E0%B8%A7', 'caf%C3%A9-menu', 'logo@2x.png', 'react@18.2.0.min.js',
            '@angular', 'deadbeef', 'facade', 'sitemap_index.xml', 'ISO-8859-1', 'sha256',
        ]);
    }

    /**
     * @covers ::looksSecretAfter
     * @dataProvider afterTriggerProvider
     */
    public function testStricterAfterTriggerWords(string $previous, string $segment, bool $secret): void
    {
        $this->assertSame($secret, SecretDetector::looksSecretAfter($segment, $previous), "$previous/$segment");
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public function afterTriggerProvider(): array
    {
        $rows = [
            ['reset', 'abc12345', true],
            ['password-reset', 'AbCdEfGh', true],
            ['reset_password', 'abcd1234efgh', true],
            ['token', 'q1w2e3r4', true],
            ['invite', 'XyZaBcDe', true],
            ['verify', '12345678', true],
            ['unsubscribe', 'user-4821', true],
            ['activate', 'AB12CD34', true],
            ['magic', 'hQzLmNpR', true],
            ['magic-link', 'hQzLmNpR', true],
            ['confirm', 'c0nf1rm99', true],
            ['share', 'aB3dEfGh', true],
            ['SHARE', 'aB3dEfGh', true],
            // Not strict enough to hide
            ['reset', 'abc1234', false],
            ['reset', 'password', false],
            ['verify', 'email-address', false],
            ['share', '123', false],
            ['users', 'abc12345', false],
            ['shareholders', 'abc12345', false],
            ['', 'AbCdEfGh', false],
        ];

        $cases = [];
        foreach ($rows as $row) {
            $cases[$row[0] . '/' . $row[1]] = $row;
        }

        return $cases;
    }

    /**
     * @param list<string> $values
     * @return array<string, array{string}>
     */
    private static function cases(array $values): array
    {
        $cases = [];
        foreach ($values as $value) {
            $cases[$value === '' ? '(empty)' : $value] = [$value];
        }

        return $cases;
    }
}
