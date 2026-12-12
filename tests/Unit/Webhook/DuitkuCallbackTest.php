<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use PHPUnit\Framework\TestCase;

class DuitkuCallbackTest extends TestCase
{
    private const CONFIG = ['merchant_code' => 'D123', 'api_key' => 'apikey'];

    private static function fields(array $override = []): array
    {
        $fields = [
            'merchantCode' => 'D123',
            'amount' => '25000',
            'merchantOrderId' => 'ORD-5',
            'resultCode' => '00',
            'reference' => 'DK1',
        ];
        $fields['signature'] = md5('D123' . '25000' . 'ORD-5' . 'apikey');

        return array_merge($fields, $override);
    }

    /**
     * @param mixed $payload
     */
    private function handle($payload, array $config = self::CONFIG): array
    {
        return (new CallbackController())->handle('duitku', $payload, $config, []);
    }

    public function testFormUrlEncodedRawBody(): void
    {
        $r = $this->handle(http_build_query(self::fields()));

        $this->assertSame('success', $r['status']);
        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame(25000.0, $r['amount']);
        $this->assertSame('DK1', $r['reference']);
    }

    public function testPostArray(): void
    {
        $this->assertSame('success', $this->handle(self::fields())['status']);
    }

    public function testTamperedAmountIsRejected(): void
    {
        $this->assertSame(401, $this->handle(self::fields(['amount' => '1']))['http_code']);
    }

    public function testFailedResultCode(): void
    {
        $this->assertSame(PaymentStatus::FAILED, $this->handle(self::fields(['resultCode' => '01']))['transaction_status']);
    }

    public function testEmptyApiKeyIsRejected(): void
    {
        $this->assertSame('invalid_config', $this->handle(self::fields(), ['merchant_code' => 'D123', 'api_key' => ''])['error_code']);
    }
}
