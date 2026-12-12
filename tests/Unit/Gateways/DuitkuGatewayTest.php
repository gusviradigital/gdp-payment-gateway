<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Gateways;

use GusviraDigital\GdpPaymentGateway\Controllers\DuitkuController;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Gateways\DuitkuGateway;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Tests\Fakes\FakeDuitkuGateway;
use PHPUnit\Framework\TestCase;

class DuitkuGatewayTest extends TestCase
{
    private const PARAMS = [
        'order_id' => 'ORD-7',
        'amount' => 25000,
        'method' => 'BC',
        'description' => 'Pembayaran',
        'customer_details' => [
            'first_name' => 'Budi',
            'last_name' => 'Santoso Wijaya Kusuma',
            'email' => 'budi@example.com',
            'phone' => '08123456789',
        ],
    ];

    public function testDoesNotDependOnDuitkuSdk(): void
    {
        $composer = (string) file_get_contents(dirname(__DIR__, 3) . '/composer.json');
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Gateways/DuitkuGateway.php');

        $this->assertStringNotContainsString('duitkupg/duitku-php', $composer);
        $this->assertStringNotContainsString('use Duitku\\', $source);
    }

    public function testV2InquiryRequest(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true, 'https://shop.test/return', 'https://shop.test/callback');

        $response = $gateway->createTransaction(self::PARAMS);

        $this->assertInstanceOf(PaymentResponse::class, $response);
        $this->assertSame('https://pay.test/DK-REF', $response->paymentUrl);
        $this->assertSame('DK-REF', $response->reference);
        $this->assertSame('7007', $response->payload['vaNumber']);

        $request = $gateway->requests[0];
        $this->assertSame('https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry', $request['url']);
        $this->assertSame('D123', $request['body']['merchantCode']);
        $this->assertSame('BC', $request['body']['paymentMethod']);
        $this->assertSame(25000, $request['body']['paymentAmount']);
        $this->assertSame(md5('D123' . 'ORD-7' . '25000' . 'apikey'), $request['body']['signature']);
        $this->assertSame('https://shop.test/callback', $request['body']['callbackUrl']);
        $this->assertSame(20, mb_strlen($request['body']['customerVaName']), 'customerVaName dibatasi 20 karakter');
        $this->assertArrayNotHasKey('itemDetails', $request['body']);
    }

    public function testProductionUrl(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', false);
        $gateway->createTransaction(self::PARAMS);

        $this->assertStringStartsWith('https://passport.duitku.com/', $gateway->requests[0]['url']);
    }

    public function testPopInvoiceRequest(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true, null, null, 'pop');
        $params = self::PARAMS;
        unset($params['method']);

        $gateway->createTransaction($params);

        $request = $gateway->requests[0];
        $this->assertSame('https://api-sandbox.duitku.com/api/merchant/createInvoice', $request['url']);
        $this->assertArrayNotHasKey('signature', $request['body']);
        $this->assertSame([['name' => 'Pembayaran', 'price' => 25000, 'quantity' => 1]], $request['body']['itemDetails']);

        $headers = implode("\n", $request['headers']);
        $this->assertMatchesRegularExpression('/^x-duitku-timestamp: (\d+)$/m', $headers);
        preg_match('/^x-duitku-timestamp: (\d+)$/m', $headers, $m);
        $this->assertStringContainsString('x-duitku-signature: ' . hash('sha256', 'D123' . $m[1] . 'apikey'), $headers);
        $this->assertStringContainsString('x-duitku-merchantcode: D123', $headers);
    }

    public function testV2RequiresMethod(): void
    {
        $params = self::PARAMS;
        unset($params['method']);

        $this->expectException(InvalidParameterException::class);
        (new FakeDuitkuGateway('D123', 'apikey', true))->createTransaction($params);
    }

    public function testRequiresCredentials(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new DuitkuGateway('', ''))->createTransaction(self::PARAMS);
    }

    public function testHttpErrorBecomesGatewayException(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true);
        $gateway->response = [400, '{"Message":"Minimum Payment 10000 IDR"}'];

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Minimum Payment');
        $gateway->createTransaction(self::PARAMS);
    }

    public function testNonJsonResponseIsRejected(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true);
        $gateway->response = [502, '<html>Bad Gateway</html>'];

        try {
            $gateway->createTransaction(self::PARAMS);
            $this->fail('GatewayException diharapkan');
        } catch (GatewayException $e) {
            $this->assertStringNotContainsString('<html>', $e->getMessage(), 'Raw response tidak boleh masuk pesan exception');
        }
    }

    public function testMissingPaymentUrlIsRejected(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true);
        $gateway->response = [200, '{"statusCode":"01","statusMessage":"Payment channel not available"}'];

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Payment channel not available');
        $gateway->createTransaction(self::PARAMS);
    }

    public function testCheckStatusSignature(): void
    {
        $gateway = new FakeDuitkuGateway('D123', 'apikey', true);
        $gateway->response = [200, '{"merchantOrderId":"ORD-7","statusCode":"00"}'];

        $this->assertSame('00', $gateway->checkStatus('ORD-7')['statusCode']);
        $this->assertSame('https://sandbox.duitku.com/webapi/api/merchant/transactionStatus', $gateway->requests[0]['url']);
        $this->assertSame(md5('D123' . 'ORD-7' . 'apikey'), $gateway->requests[0]['body']['signature']);
    }

    public function testControllerExposesCamelCaseFields(): void
    {
        $response = new PaymentResponse('https://pay.test/x', 'DK-REF', 'PENDING', ['vaNumber' => '7007', 'qrString' => 'QR', 'paymentUrl' => 'https://pay.test/x']);

        $data = (new DuitkuController([]))->prepareTransientData($response, []);

        $this->assertSame('7007', $data['va_number']);
        $this->assertSame('QR', $data['qr_string']);
        $this->assertSame('https://pay.test/x', $data['payment_url']);
    }
}
