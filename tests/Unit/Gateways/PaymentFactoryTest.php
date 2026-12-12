<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Gateways;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidProviderException;
use GusviraDigital\GdpPaymentGateway\Gateways\DuitkuGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\MidtransGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\PaypalGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\TripayGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\XenditGateway;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentFactory;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class PaymentFactoryTest extends TestCase
{
    /**
     * @return mixed
     */
    private static function prop(object $object, string $name)
    {
        $p = new ReflectionProperty($object, $name);
        $p->setAccessible(true);

        return $p->getValue($object);
    }

    /**
     * @dataProvider providerClassProvider
     */
    public function testCreatesGateway(string $provider, array $config, string $class): void
    {
        $this->assertInstanceOf($class, PaymentFactory::create($provider, $config));
    }

    public static function providerClassProvider(): array
    {
        return [
            ['midtrans', ['server_key' => 'k'], MidtransGateway::class],
            ['XENDIT', ['api_key' => 'k'], XenditGateway::class],
            ['tripay', [], TripayGateway::class],
            ['duitku', [], DuitkuGateway::class],
            ['paypal', ['client_id' => 'i', 'client_secret' => 's'], PaypalGateway::class],
        ];
    }

    public function testUnknownProvider(): void
    {
        $this->expectException(InvalidProviderException::class);
        PaymentFactory::create('abc', []);
    }

    public function testStringBooleansAreParsed(): void
    {
        $gateway = PaymentFactory::create('midtrans', ['server_key' => 'k', 'is_production' => 'false']);

        $this->assertFalse(self::prop($gateway, 'isProduction'), 'String "false" tidak boleh terbaca true');
    }

    public function testMidtransReturnUrlIsPassed(): void
    {
        $gateway = PaymentFactory::create('midtrans', ['server_key' => 'k', 'return_url' => 'https://shop.test/finish']);

        $this->assertSame('https://shop.test/finish', self::prop($gateway, 'returnUrl'));
    }

    public function testPaypalExchangeRateIsPassed(): void
    {
        $gateway = PaymentFactory::create('paypal', ['client_id' => 'i', 'client_secret' => 's', 'exchange_rate' => '15500']);

        $this->assertSame(15500.0, self::prop($gateway, 'exchangeRate'));
    }
}
