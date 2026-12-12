<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Tests\Fakes\FakePaypalWebhookVerifier;
use GusviraDigital\GdpPaymentGateway\Tests\Fakes\TestablePaypalController;
use PHPUnit\Framework\TestCase;

class PaypalCallbackTest extends TestCase
{
    private const BODY = '{"id":"WH-1","event_type":"PAYMENT.CAPTURE.COMPLETED","resource":{"id":"CAP-1","custom_id":"ORD-6","amount":{"currency_code":"USD","value":"10.50"}}}';

    private const CONFIG = [
        'client_id' => 'cid',
        'client_secret' => 'sec',
        'webhook_id' => 'WHID',
        'sandbox_mode' => true,
    ];

    private const HEADERS = [
        'PAYPAL-AUTH-ALGO' => 'SHA256withRSA',
        'PAYPAL-CERT-URL' => 'https://api.paypal.com/v1/notifications/certs/CERT',
        'PAYPAL-TRANSMISSION-ID' => 't1',
        'PAYPAL-TRANSMISSION-SIG' => 'sig',
        'PAYPAL-TRANSMISSION-TIME' => '2026-12-12T00:00:00Z',
    ];

    protected function setUp(): void
    {
        FakePaypalWebhookVerifier::reset();
    }

    private static function event(string $eventType): string
    {
        return str_replace('PAYMENT.CAPTURE.COMPLETED', $eventType, self::BODY);
    }

    // --- Lewat CallbackController asli (tanpa jaringan: ditolak sebelum request) ---

    public function testMissingWebhookIdIsRejected(): void
    {
        $r = (new CallbackController())->handle('paypal', self::BODY, ['client_id' => 'cid', 'client_secret' => 'sec'], self::HEADERS);

        $this->assertSame('invalid_config', $r['error_code']);
    }

    public function testMissingPaypalHeadersIsRejected(): void
    {
        $this->assertSame(401, (new CallbackController())->handle('paypal', self::BODY, self::CONFIG, [])['http_code']);
    }

    public function testNonPaypalCertUrlIsRejected(): void
    {
        $headers = array_merge(self::HEADERS, ['PAYPAL-CERT-URL' => 'https://evil.example.com/cert']);

        $this->assertSame(401, (new CallbackController())->handle('paypal', self::BODY, self::CONFIG, $headers)['http_code']);
    }

    // --- Lewat controller dengan verifier palsu ---

    public function testVerifiedCaptureCompleted(): void
    {
        $r = (new TestablePaypalController(self::CONFIG))->handleCallback(self::BODY, self::HEADERS);

        $this->assertSame(PaymentStatus::SUCCESS, $r['transaction_status']);
        $this->assertSame('ORD-6', $r['order_id']);
        $this->assertSame(10.5, $r['amount']);
        $this->assertSame('USD', $r['currency']);
        $this->assertSame('CAP-1', $r['reference']);
    }

    public function testVerificationRequestContainsOriginalEvent(): void
    {
        (new TestablePaypalController(self::CONFIG))->handleCallback(self::BODY, self::HEADERS);

        $request = FakePaypalWebhookVerifier::$requests['/v1/notifications/verify-webhook-signature'];
        $sent = json_decode($request['body'], true);

        $this->assertSame('WHID', $sent['webhook_id']);
        $this->assertSame(json_decode(self::BODY, true), $sent['webhook_event']);
        $this->assertStringContainsString(self::BODY, $request['body'], 'webhook_event harus raw body, bukan hasil re-encode');
        $this->assertContains('Authorization: Bearer FAKE-TOKEN', $request['headers']);
    }

    public function testFailedVerificationIsRejected(): void
    {
        FakePaypalWebhookVerifier::$verificationStatus = 'FAILURE';

        $this->expectException(VerificationFailedException::class);
        (new TestablePaypalController(self::CONFIG))->handleCallback(self::BODY, self::HEADERS);
    }

    public function testPaypalApiErrorThrowsGatewayException(): void
    {
        FakePaypalWebhookVerifier::$verifyHttpStatus = 500;

        $this->expectException(GatewayException::class);
        (new TestablePaypalController(self::CONFIG))->handleCallback(self::BODY, self::HEADERS);
    }

    public function testArrayPayloadIsRejected(): void
    {
        $this->expectException(InvalidPayloadException::class);
        (new TestablePaypalController(self::CONFIG))->handleCallback(json_decode(self::BODY, true), self::HEADERS);
    }

    public function testOrderApprovedIsPendingAndRequiresCapture(): void
    {
        $r = (new TestablePaypalController(self::CONFIG))->handleCallback(self::event('CHECKOUT.ORDER.APPROVED'), self::HEADERS);

        $this->assertSame(PaymentStatus::PENDING, $r['transaction_status']);
        $this->assertTrue($r['requires_capture']);
    }

    /**
     * @dataProvider eventProvider
     */
    public function testEventMapping(string $eventType, string $expected): void
    {
        $r = (new TestablePaypalController(self::CONFIG))->handleCallback(self::event($eventType), self::HEADERS);

        $this->assertSame($expected, $r['transaction_status']);
    }

    public static function eventProvider(): array
    {
        return [
            ['PAYMENT.CAPTURE.PENDING', PaymentStatus::PENDING],
            ['PAYMENT.CAPTURE.DENIED', PaymentStatus::FAILED],
            ['PAYMENT.CAPTURE.DECLINED', PaymentStatus::FAILED],
            ['PAYMENT.CAPTURE.REFUNDED', PaymentStatus::REFUNDED],
            ['PAYMENT.CAPTURE.REVERSED', PaymentStatus::REFUNDED],
            ['SOMETHING.ELSE', PaymentStatus::UNKNOWN],
        ];
    }

    public function testEventWithoutCustomIdIsIgnored(): void
    {
        $r = (new TestablePaypalController(self::CONFIG))->handleCallback('{"event_type":"X","resource":{}}', self::HEADERS);

        $this->assertSame('ignored', $r['status']);
    }
}
