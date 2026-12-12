<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Support;

use GusviraDigital\GdpPaymentGateway\Controllers\MidtransController;
use GusviraDigital\GdpPaymentGateway\Events\PaymentEvent;
use GusviraDigital\GdpPaymentGateway\Events\PaymentRefunded;
use GusviraDigital\GdpPaymentGateway\Events\PaymentSuccess;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidProviderException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\ConfigCache;
use GusviraDigital\GdpPaymentGateway\Support\PaymentChannelRegistry;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Support\Providers;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    public function testProviders(): void
    {
        $this->assertSame(['midtrans', 'xendit', 'tripay', 'duitku', 'paypal', 'manual'], Providers::names());
        $this->assertTrue(Providers::isSupported(' MIDTRANS '));
        $this->assertInstanceOf(MidtransController::class, Providers::controller('Midtrans', []));
    }

    public function testUnknownProviderController(): void
    {
        $this->expectException(InvalidProviderException::class);
        Providers::controller('abc', []);
    }

    /**
     * @dataProvider exceptionProvider
     */
    public function testExceptionsShareInterface(string $class): void
    {
        $e = new $class('detail internal');

        $this->assertInstanceOf(PaymentExceptionInterface::class, $e);
        $this->assertNotSame('', $e->getUserMessage());
    }

    public static function exceptionProvider(): array
    {
        return [
            [InvalidConfigException::class],
            [InvalidProviderException::class],
            [VerificationFailedException::class],
            [InvalidPayloadException::class],
            [GatewayException::class],
            [InvalidParameterException::class],
        ];
    }

    public function testGatewayUserMessageHidesDetails(): void
    {
        $e = new GatewayException('HTTP 401 {"server_key":"SB-Mid-server-xxx"}');

        $this->assertStringNotContainsString('server_key', $e->getUserMessage());
    }

    public function testInvalidParameterIsBackwardCompatible(): void
    {
        $this->assertInstanceOf(InvalidArgumentException::class, new InvalidParameterException('x'));
    }

    /**
     * @dataProvider eventProvider
     */
    public function testEventFromCallbackResult(string $status, ?string $expectedClass): void
    {
        $event = PaymentEvent::fromCallbackResult([
            'status' => 'success',
            'provider' => 'midtrans',
            'transaction_status' => $status,
            'order_id' => 'ORD-1',
            'amount' => 1000.0,
            'currency' => 'IDR',
            'reference' => 'r1',
            'raw_response' => [],
        ]);

        if ($expectedClass === null) {
            $this->assertNull($event);

            return;
        }

        $this->assertInstanceOf($expectedClass, $event);
        $this->assertSame($status, $event->status());
        $this->assertSame('ORD-1', $event->orderId);
        $this->assertSame('r1', $event->transactionId);
    }

    public static function eventProvider(): array
    {
        return [
            [PaymentStatus::SUCCESS, PaymentSuccess::class],
            [PaymentStatus::REFUNDED, PaymentRefunded::class],
            [PaymentStatus::UNKNOWN, null],
        ];
    }

    public function testNoEventForErrorResult(): void
    {
        $this->assertNull(PaymentEvent::fromCallbackResult(['status' => 'error']));
    }

    /**
     * @dataProvider responseStatusProvider
     */
    public function testPaymentResponseTransactionStatus(string $raw, string $expected): void
    {
        $this->assertSame($expected, (new PaymentResponse('', 'r', $raw))->transactionStatus());
    }

    public static function responseStatusProvider(): array
    {
        return [
            ['PENDING', PaymentStatus::PENDING],
            ['pending', PaymentStatus::PENDING],
            ['REQUIRES_ACTION', PaymentStatus::PENDING],
            ['settlement', PaymentStatus::SUCCESS],
            ['EXPIRED', PaymentStatus::EXPIRED],
            ['deny', PaymentStatus::FAILED],
            ['???', PaymentStatus::UNKNOWN],
        ];
    }

    public function testChannelRegistryTripayPermata(): void
    {
        $channels = (new PaymentChannelRegistry([
            'tripay_enabled' => true,
            'tripay_enabled_channels' => ['PERMATAVA' => true, 'BRIVA' => false],
        ]))->getActiveChannels();

        $methods = $channels->data['virtual_account']['methods'];
        $this->assertArrayHasKey('tripay-PERMATAVA', $methods);
        $this->assertArrayNotHasKey('tripay-BRIVA', $methods);
    }

    public function testConfigCacheUsesConfiguredDirectory(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gdp-cache-test-' . bin2hex(random_bytes(4));
        ConfigCache::setPath($dir);

        try {
            ConfigCache::set('k', 123.5, 60);
            $this->assertSame(123.5, ConfigCache::get('k'));
            $this->assertCount(1, glob($dir . '/*.cache') ?: []);

            ConfigCache::delete('k');
            $this->assertSame('none', ConfigCache::get('k', 'none'));
        } finally {
            ConfigCache::setPath(null);
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }
}
