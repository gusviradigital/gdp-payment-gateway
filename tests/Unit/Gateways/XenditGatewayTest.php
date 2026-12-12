<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Gateways;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Gateways\XenditGateway;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Menguji pembentukan payload Xendit tanpa request jaringan.
 */
class XenditGatewayTest extends TestCase
{
    /**
     * @param object|string $target
     * @return mixed
     */
    private static function call($target, string $method, array $args)
    {
        $m = new ReflectionMethod($target, $method);
        $m->setAccessible(true);

        return $m->invokeArgs(is_object($target) ? $target : null, $args);
    }

    public function testDoesNotDependOnWordpress(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Gateways/XenditGateway.php');

        $this->assertDoesNotMatchRegularExpression('/\b(wp_remote_\w+|home_url|is_wp_error)\s*\(/', $source);
    }

    public function testItemsUseSiteUrlAndDefaults(): void
    {
        $gateway = new XenditGateway('xnd_test', 'https://shop.test/return', 'coreapi', ['site_url' => 'https://shop.test']);

        $items = self::call($gateway, 'itemsPayload', [[['name' => 'Kaos', 'price' => 50000, 'quantity' => 2]]]);

        $this->assertSame('https://shop.test', $items[0]['url']);
        $this->assertSame('General', $items[0]['category']);
        $this->assertSame('item-1', $items[0]['reference_id']);
        $this->assertSame(2.0, $items[0]['quantity']);
    }

    public function testItemUrlIsOmittedWithoutSiteUrl(): void
    {
        $items = self::call(new XenditGateway('xnd_test'), 'itemsPayload', [[['name' => 'A', 'price' => 1, 'quantity' => 1]]]);

        $this->assertArrayNotHasKey('url', $items[0]);
    }

    public function testDirectDebitRequiresRealContactData(): void
    {
        $this->expectException(InvalidParameterException::class);
        self::call(XenditGateway::class, 'directDebitMethod', ['DD_MANDIRI', ['customer_details' => []], 'https://r']);
    }

    public function testBriDirectDebitRequiresCardData(): void
    {
        $this->expectException(InvalidParameterException::class);
        self::call(XenditGateway::class, 'directDebitMethod', ['DD_BRI', ['customer_details' => ['email' => 'a@b.c', 'phone' => '0812']], 'https://r']);
    }

    public function testDefaultCustomerName(): void
    {
        $this->assertSame('Customer', self::call(XenditGateway::class, 'customerName', [[]]));
        $this->assertSame('Budi Santoso', self::call(XenditGateway::class, 'customerName', [['first_name' => 'Budi', 'last_name' => 'Santoso']]));
    }

    /**
     * @dataProvider methodTypeProvider
     */
    public function testResolveMethodType(string $code, string $type): void
    {
        $this->assertSame($type, self::call(XenditGateway::class, 'resolveMethodType', [$code]));
    }

    public static function methodTypeProvider(): array
    {
        return [
            ['BCA', 'VIRTUAL_ACCOUNT'],
            ['OVO', 'EWALLET'],
            ['QRIS', 'QR_CODE'],
            ['ALFAMART', 'OVER_THE_COUNTER'],
            ['CREDIT_CARD', 'CARD'],
            ['KREDIVO', 'PAYLATER'],
            ['DD_MANDIRI', 'DIRECT_DEBIT'],
        ];
    }

    public function testResponseIsNormalized(): void
    {
        /** @var PaymentResponse $response */
        $response = self::call(new XenditGateway('xnd_test'), 'toPaymentResponse', [[
            'id' => 'pr-1',
            'status' => 'REQUIRES_ACTION',
            'actions' => [['action' => 'QR_CODE', 'url' => 'https://qr']],
            'payment_method' => ['virtual_account' => [
                'channel_code' => 'BCA',
                'channel_properties' => ['virtual_account_number' => '123'],
            ]],
        ]]);

        $this->assertSame('https://qr', $response->paymentUrl);
        $this->assertSame('pr-1', $response->reference);
        $this->assertSame('123', $response->payload['va_numbers'][0]['va_number']);
        $this->assertSame('generate-qr-code', end($response->payload['actions'])['name']);
        $this->assertSame('pending', $response->transactionStatus());
    }
}
