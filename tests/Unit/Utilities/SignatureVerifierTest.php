<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Utilities;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Utilities\SignatureVerifier;
use PHPUnit\Framework\TestCase;

class SignatureVerifierTest extends TestCase
{
    public function testMidtrans(): void
    {
        $sig = hash('sha512', 'ORD' . '200' . '1000.00' . 'key');

        $this->assertTrue(SignatureVerifier::verifyMidtrans('ORD', '200', '1000.00', 'key', $sig));
        $this->assertFalse(SignatureVerifier::verifyMidtrans('ORD', '200', '1.00', 'key', $sig));
        $this->assertFalse(SignatureVerifier::verifyMidtrans('ORD', '200', '1000.00', 'key', ''));
    }

    public function testTripay(): void
    {
        $sig = hash_hmac('sha256', '{"a":1}', 'pk');

        $this->assertTrue(SignatureVerifier::verifyTripay('{"a":1}', 'pk', $sig));
        $this->assertFalse(SignatureVerifier::verifyTripay('{"a": 1}', 'pk', $sig));
    }

    public function testDuitkuAcceptsUppercaseSignature(): void
    {
        $sig = strtoupper(md5('M' . '1000' . 'ORD' . 'key'));

        $this->assertTrue(SignatureVerifier::verifyDuitku('M', '1000', 'ORD', 'key', $sig));
    }

    public function testXendit(): void
    {
        $this->assertTrue(SignatureVerifier::verifyXendit('tok', 'tok'));
        $this->assertFalse(SignatureVerifier::verifyXendit('', 'tok'));
        $this->assertFalse(SignatureVerifier::verifyXendit('TOK', 'tok'));
    }

    /**
     * @dataProvider emptySecretProvider
     */
    public function testEmptySecretFailsClosed(callable $verify): void
    {
        $this->expectException(InvalidConfigException::class);
        $verify();
    }

    public static function emptySecretProvider(): array
    {
        return [
            'midtrans' => [static function (): bool {
                return SignatureVerifier::verifyMidtrans('o', '200', '1', '', hash('sha512', 'o2001'));
            }],
            'tripay' => [static function (): bool {
                return SignatureVerifier::verifyTripay('{}', ' ', hash_hmac('sha256', '{}', ' '));
            }],
            'duitku api_key' => [static function (): bool {
                return SignatureVerifier::verifyDuitku('M', '1', 'o', '', md5('M1o'));
            }],
            'duitku merchant_code' => [static function (): bool {
                return SignatureVerifier::verifyDuitku('', '1', 'o', 'k', md5('1ok'));
            }],
            'xendit' => [static function (): bool {
                return SignatureVerifier::verifyXendit('', '');
            }],
        ];
    }
}
