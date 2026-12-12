<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use PHPUnit\Framework\TestCase;

class MidtransCallbackTest extends TestCase
{
    private const SERVER_KEY = 'SB-Mid-server-TEST';

    private static function payload(string $status, ?string $fraud = null, string $key = self::SERVER_KEY, string $amount = '150000.00'): string
    {
        $p = [
            'order_id' => 'ORD-1',
            'status_code' => '200',
            'gross_amount' => $amount,
            'transaction_status' => $status,
            'transaction_id' => 'trx-9',
            'currency' => 'IDR',
        ];
        if ($fraud !== null) {
            $p['fraud_status'] = $fraud;
        }
        $p['signature_key'] = hash('sha512', $p['order_id'] . $p['status_code'] . $p['gross_amount'] . $key);

        return (string) json_encode($p);
    }

    private function handle(string $payload, array $config = ['server_key' => self::SERVER_KEY]): array
    {
        return (new CallbackController())->handle('midtrans', $payload, $config, []);
    }

    public function testSettlementIsSuccessWithAmount(): void
    {
        $r = $this->handle(self::payload('settlement'));

        $this->assertSame('success', $r['status']);
        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame('ORD-1', $r['order_id']);
        $this->assertSame(150000.0, $r['amount']);
        $this->assertSame('trx-9', $r['reference']);
    }

    /**
     * @dataProvider statusProvider
     */
    public function testStatusMapping(string $midtransStatus, ?string $fraud, string $expected): void
    {
        $this->assertSame($expected, $this->handle(self::payload($midtransStatus, $fraud))['transaction_status']);
    }

    public static function statusProvider(): array
    {
        return [
            'capture accept' => ['capture', 'accept', PaymentStatus::SUCCESS],
            'capture challenge' => ['capture', 'challenge', PaymentStatus::PENDING],
            'capture deny' => ['capture', 'deny', PaymentStatus::FAILED],
            'pending' => ['pending', null, PaymentStatus::PENDING],
            'deny' => ['deny', null, PaymentStatus::FAILED],
            'cancel' => ['cancel', null, PaymentStatus::FAILED],
            'expire' => ['expire', null, PaymentStatus::EXPIRED],
            'refund' => ['refund', null, PaymentStatus::REFUNDED],
            'partial_refund' => ['partial_refund', null, PaymentStatus::REFUNDED],
            'tidak dikenal' => ['something_new', null, PaymentStatus::UNKNOWN],
        ];
    }

    public function testWrongSignatureIsRejected(): void
    {
        $r = $this->handle(self::payload('settlement', null, 'kunci-palsu'));

        $this->assertSame('error', $r['status']);
        $this->assertSame('invalid_signature', $r['error_code']);
        $this->assertSame(401, $r['http_code']);
    }

    public function testTamperedAmountIsRejected(): void
    {
        $payload = json_decode(self::payload('settlement'), true);
        $payload['gross_amount'] = '1000.00';

        $this->assertSame(401, $this->handle((string) json_encode($payload))['http_code']);
    }

    public function testEmptyServerKeyCannotBeForged(): void
    {
        // Tanpa server_key, signature bisa dihitung siapa saja; harus ditolak.
        $r = $this->handle(self::payload('settlement', null, ''), ['server_key' => '']);

        $this->assertSame('invalid_config', $r['error_code']);
        $this->assertSame(500, $r['http_code']);
    }

    /**
     * @dataProvider invalidPayloadProvider
     */
    public function testInvalidPayloadIsRejected(string $payload): void
    {
        $this->assertSame(400, $this->handle($payload)['http_code']);
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            'kosong' => [''],
            'bukan json' => ['bukan-json'],
            'field kurang' => ['{"order_id":"x"}'],
        ];
    }
}
