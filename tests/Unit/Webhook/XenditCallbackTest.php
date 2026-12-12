<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use PHPUnit\Framework\TestCase;

class XenditCallbackTest extends TestCase
{
    private const CONFIG = ['callback_token' => 'rahasia'];

    private static function invoice(string $status = 'PAID'): string
    {
        return (string) json_encode([
            'id' => 'inv-1',
            'external_id' => 'ORD-2',
            'status' => $status,
            'paid_amount' => 50000,
            'currency' => 'IDR',
        ]);
    }

    private function handle(string $payload, array $headers, array $config = self::CONFIG): array
    {
        return (new CallbackController())->handle('xendit', $payload, $config, $headers);
    }

    public function testMissingCallbackTokenConfigIsRejected(): void
    {
        $this->assertSame('invalid_config', $this->handle(self::invoice(), ['X-Callback-Token' => 'x'], [])['error_code']);
    }

    public function testWrongOrMissingTokenIsRejected(): void
    {
        $this->assertSame(401, $this->handle(self::invoice(), ['X-Callback-Token' => 'salah'])['http_code']);
        $this->assertSame(401, $this->handle(self::invoice(), [])['http_code']);
    }

    /**
     * @dataProvider headerStyleProvider
     */
    public function testTokenHeaderIsCaseInsensitive(array $headers): void
    {
        $r = $this->handle(self::invoice(), $headers);

        $this->assertSame('success', $r['status']);
        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame(50000.0, $r['amount']);
        $this->assertSame('inv-1', $r['reference']);
    }

    public static function headerStyleProvider(): array
    {
        return [
            'getallheaders()' => [['X-Callback-Token' => 'rahasia']],
            'huruf kecil' => [['x-callback-token' => 'rahasia']],
            '$_SERVER' => [['HTTP_X_CALLBACK_TOKEN' => 'rahasia']],
            'PSR-7 array' => [['X-Callback-Token' => ['rahasia']]],
        ];
    }

    public function testInvoiceExpired(): void
    {
        $r = $this->handle(self::invoice('EXPIRED'), ['X-Callback-Token' => 'rahasia']);

        $this->assertSame(PaymentStatus::EXPIRED, $r['transaction_status']);
    }

    public function testPaymentRequestWebhook(): void
    {
        $payload = (string) json_encode([
            'event' => 'payment.succeeded',
            'data' => [
                'reference_id' => 'ORD-3',
                'status' => 'SUCCEEDED',
                'amount' => 75000,
                'currency' => 'IDR',
                'payment_request_id' => 'pr-1',
            ],
        ]);

        $r = $this->handle($payload, ['X-Callback-Token' => 'rahasia']);

        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame('ORD-3', $r['order_id']);
        $this->assertSame('pr-1', $r['reference']);
    }

    public function testHeadersAreReadFromRequestWhenNotGiven(): void
    {
        $_SERVER['HTTP_X_CALLBACK_TOKEN'] = 'rahasia';

        try {
            $r = (new CallbackController())->handle('xendit', self::invoice(), self::CONFIG);
            $this->assertSame('success', $r['status']);
        } finally {
            unset($_SERVER['HTTP_X_CALLBACK_TOKEN']);
        }
    }
}
