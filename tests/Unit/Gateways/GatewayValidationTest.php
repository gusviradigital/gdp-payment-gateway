<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Gateways;

use GusviraDigital\GdpPaymentGateway\Controllers\MidtransController;
use GusviraDigital\GdpPaymentGateway\Controllers\XenditController;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Gateways\MidtransGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\PaypalGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\TripayGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\XenditGateway;
use PHPUnit\Framework\TestCase;

/**
 * Validasi yang terjadi SEBELUM request ke gateway (tanpa jaringan).
 */
class GatewayValidationTest extends TestCase
{
    public function testControllerValidatesBeforeCallingGateway(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new XenditController(['api_key' => 'x']))->createTransaction(['order_id' => 'X', 'amount' => -5]);
    }

    public function testMidtransEmptyServerKey(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new MidtransGateway(''))->createTransaction(['order_id' => 'A', 'amount' => 1000]);
    }

    public function testMidtransControllerEmptyServerKey(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new MidtransController([]))->createTransaction(['order_id' => 'A', 'amount' => 1000]);
    }

    public function testMidtransCreditCardRequiresToken(): void
    {
        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('token_id');
        (new MidtransController(['server_key' => 'k']))->createTransaction(['order_id' => 'A', 'amount' => 1000, 'method' => 'credit_card']);
    }

    public function testMidtransUnknownMethod(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new MidtransController(['server_key' => 'k']))->createTransaction(['order_id' => 'A', 'amount' => 1000, 'method' => 'xyz']);
    }

    public function testXenditEmptyApiKey(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new XenditGateway(''))->createTransaction(['order_id' => 'A', 'amount' => 1000]);
    }

    public function testXenditCoreApiRequiresMethod(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new XenditGateway('xnd_test', '', 'coreapi'))->createTransaction(['order_id' => 'A', 'amount' => 1000]);
    }

    public function testTripayRequiresCustomerEmail(): void
    {
        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('email');
        (new TripayGateway('k', 'p', 'T1'))->createTransaction(['order_id' => 'A', 'amount' => 1000]);
    }

    public function testTripayItemTotalMustMatchAmount(): void
    {
        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Total item');
        (new TripayGateway('k', 'p', 'T1'))->createTransaction([
            'order_id' => 'A',
            'amount' => 1000,
            'customer_details' => ['email' => 'a@b.c'],
            'item_details' => [['name' => 'x', 'price' => 400, 'quantity' => 2]],
        ]);
    }

    public function testTripayRejectsFractionalPrice(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new TripayGateway('k', 'p', 'T1'))->createTransaction([
            'order_id' => 'A',
            'amount' => 1000,
            'customer_details' => ['email' => 'a@b.c'],
            'item_details' => [['name' => 'x', 'price' => 999.5, 'quantity' => 1]],
        ]);
    }

    public function testPaypalRejectsUnreasonableExchangeRate(): void
    {
        $this->expectException(InvalidConfigException::class);
        new PaypalGateway('id', 'sec', true, null, null, null, 1.0);
    }

    public function testPaypalRequiresCredentials(): void
    {
        $this->expectException(InvalidConfigException::class);
        new PaypalGateway('', '');
    }

    public function testPaypalRejectsAmountBelowOneCent(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new PaypalGateway('id', 'sec', true, null, null, null, 16000.0))->createTransaction(['order_id' => 'A', 'amount' => 50]);
    }
}
