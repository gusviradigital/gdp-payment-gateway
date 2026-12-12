<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use PHPUnit\Framework\TestCase;

class TripayCallbackTest extends TestCase
{
    private const PRIVATE_KEY = 'private-key-test';
    private const BODY = '{"reference":"T123","merchant_ref":"ORD-4","status":"PAID","total_amount":100000}';

    /**
     * @param mixed $payload
     */
    private function handle($payload, ?string $signature = null, string $event = 'payment_status', string $key = self::PRIVATE_KEY): array
    {
        $signature = $signature ?? hash_hmac('sha256', is_string($payload) ? $payload : '', $key);

        return (new CallbackController())->handle('tripay', $payload, ['private_key' => $key], [
            'X-Callback-Signature' => $signature,
            'X-Callback-Event' => $event,
        ]);
    }

    public function testValidRawBody(): void
    {
        $r = $this->handle(self::BODY);

        $this->assertSame('success', $r['status']);
        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame('ORD-4', $r['order_id']);
        $this->assertSame(100000.0, $r['amount']);
        $this->assertSame('T123', $r['reference']);
    }

    public function testDecodedArrayPayloadIsRejected(): void
    {
        $r = $this->handle(json_decode(self::BODY, true), hash_hmac('sha256', self::BODY, self::PRIVATE_KEY));

        $this->assertSame(400, $r['http_code']);
    }

    public function testTamperedBodyIsRejected(): void
    {
        $sig = hash_hmac('sha256', self::BODY, self::PRIVATE_KEY);

        $this->assertSame(401, $this->handle(str_replace('100000', '1000', self::BODY), $sig)['http_code']);
    }

    public function testOtherEventsAreIgnored(): void
    {
        $this->assertSame('ignored', $this->handle(self::BODY, null, 'other_event')['status']);
    }

    public function testEmptyPrivateKeyIsRejected(): void
    {
        $this->assertSame('invalid_config', $this->handle(self::BODY, null, 'payment_status', '')['error_code']);
    }

    /**
     * @dataProvider statusProvider
     */
    public function testStatusMapping(string $tripayStatus, string $expected): void
    {
        $body = str_replace('"PAID"', '"' . $tripayStatus . '"', self::BODY);

        $this->assertSame($expected, $this->handle($body)['transaction_status']);
    }

    public static function statusProvider(): array
    {
        return [
            ['UNPAID', PaymentStatus::PENDING],
            ['FAILED', PaymentStatus::FAILED],
            ['EXPIRED', PaymentStatus::EXPIRED],
            ['REFUND', PaymentStatus::REFUNDED],
        ];
    }
}
