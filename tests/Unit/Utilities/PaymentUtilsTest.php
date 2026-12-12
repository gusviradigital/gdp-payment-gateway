<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Utilities;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use PHPUnit\Framework\TestCase;

class PaymentUtilsTest extends TestCase
{
    private array $serverBackup = [];

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
    }

    public function testValidParamsAreNormalized(): void
    {
        $params = PaymentUtils::validateTransactionParams(['order_id' => 'ORD-1', 'amount' => '15000', 'x' => 1]);

        $this->assertSame('ORD-1', $params['order_id']);
        $this->assertSame(15000, $params['amount']);
        $this->assertSame(1, $params['x']);
    }

    /**
     * @dataProvider invalidParamsProvider
     */
    public function testInvalidParamsAreRejected(array $params): void
    {
        $this->expectException(InvalidParameterException::class);
        PaymentUtils::validateTransactionParams($params);
    }

    public static function invalidParamsProvider(): array
    {
        return [
            'tanpa order_id' => [['amount' => 1000]],
            'order_id dengan spasi/html' => [['order_id' => 'A <b>', 'amount' => 1000]],
            'order_id > 50 karakter' => [['order_id' => str_repeat('a', 51), 'amount' => 1000]],
            'order_id array' => [['order_id' => ['x'], 'amount' => 1000]],
            'tanpa amount' => [['order_id' => 'A']],
            'amount nol' => [['order_id' => 'A', 'amount' => 0]],
            'amount negatif' => [['order_id' => 'A', 'amount' => -5]],
            'amount pecahan' => [['order_id' => 'A', 'amount' => 1000.5]],
            'amount bukan angka' => [['order_id' => 'A', 'amount' => '1e3x']],
        ];
    }

    /**
     * @dataProvider boolProvider
     * @param mixed $input
     */
    public function testToBool($input, ?bool $expected): void
    {
        $this->assertSame($expected, PaymentUtils::toBool($input));
    }

    public static function boolProvider(): array
    {
        return [
            [null, null],
            [true, true],
            ['false', false],
            ['0', false],
            ['off', false],
            ['', false],
            ['1', true],
            ['true', true],
            ['on', true],
            [1, true],
        ];
    }

    public function testNormalizeHeaders(): void
    {
        $this->assertSame(
            ['x-callback-token' => 'a', 'x-callback-signature' => 'b', 'content-type' => 'c'],
            PaymentUtils::normalizeHeaders([
                'X-Callback-Token' => ' a ',
                'HTTP_X_CALLBACK_SIGNATURE' => 'b',
                'Content-Type' => ['c', 'd'],
                0 => 'ignored',
            ])
        );
    }

    public function testClientIpIgnoresProxyHeadersFromUntrustedSource(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '5.6.7.8';

        $this->assertSame('203.0.113.9', PaymentUtils::getClientIp());
    }

    public function testClientIpUsesProxyHeadersFromTrustedProxy(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '5.6.7.8';
        $this->assertSame('5.6.7.8', PaymentUtils::getClientIp(['203.0.113.9']));

        unset($_SERVER['HTTP_CF_CONNECTING_IP']);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'sampah, 9.9.9.9';
        $this->assertSame('9.9.9.9', PaymentUtils::getClientIp(['203.0.113.9']));
    }

    public function testSaneUsdRate(): void
    {
        $this->assertTrue(PaymentUtils::isSaneUsdRate(16000));
        $this->assertFalse(PaymentUtils::isSaneUsdRate(1));
        $this->assertFalse(PaymentUtils::isSaneUsdRate(1e9));
    }

    public function testParsePrefixedIdentifier(): void
    {
        $this->assertSame(['provider' => 'xendit', 'method' => 'all'], PaymentUtils::parse('XENDIT'));
        $this->assertSame(['provider' => 'tripay', 'method' => 'briva'], PaymentUtils::parse('tripay-BRIVA'));
        $this->assertNull(PaymentUtils::parse('foo-bar'));
    }
}
