<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Webhook;

use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Events\PaymentEvent;
use GusviraDigital\GdpPaymentGateway\Events\PaymentSuccess;
use GusviraDigital\GdpPaymentGateway\Utilities\TransactionLogger;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CallbackControllerTest extends TestCase
{
    private const KEY = 'SB-Mid-server-RAHASIA';

    /** @var array<int, array{0: string, 1: string, 2: array}> */
    private array $logs = [];

    protected function setUp(): void
    {
        $this->logs = [];
        TransactionLogger::setHandler(function (string $level, string $message, array $context): void {
            $this->logs[] = [$level, $message, $context];
        });
    }

    protected function tearDown(): void
    {
        TransactionLogger::setHandler(null);
    }

    private static function midtransPayload(string $signature = ''): string
    {
        $p = ['order_id' => 'ORD-9', 'status_code' => '200', 'gross_amount' => '5000.00', 'transaction_status' => 'settlement'];
        $p['signature_key'] = $signature !== '' ? $signature : hash('sha512', 'ORD-9' . '200' . '5000.00' . self::KEY);

        return (string) json_encode($p);
    }

    public function testUnknownProvider(): void
    {
        $r = (new CallbackController())->handle('bogus', '{}', [], []);

        $this->assertSame('invalid_provider', $r['error_code']);
        $this->assertSame(404, $r['http_code']);
    }

    public function testManualProviderIsIgnored(): void
    {
        $this->assertSame('ignored', (new CallbackController())->handle('manual', '', [], [])['status']);
    }

    public function testListenerReceivesEventForVerifiedNotification(): void
    {
        $events = [];
        $controller = new CallbackController(function (PaymentEvent $event, array $result) use (&$events): void {
            $events[] = $event;
        });

        $r = $controller->handle('midtrans', self::midtransPayload(), ['server_key' => self::KEY], []);

        $this->assertSame('success', $r['status']);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(PaymentSuccess::class, $events[0]);
        $this->assertSame('ORD-9', $events[0]->orderId);
        $this->assertSame(5000.0, $events[0]->amount);
    }

    public function testListenerIsNotCalledForInvalidSignature(): void
    {
        $called = false;
        $controller = new CallbackController(function () use (&$called): void {
            $called = true;
        });

        $r = $controller->handle('midtrans', self::midtransPayload('x'), ['server_key' => self::KEY], []);

        $this->assertSame(401, $r['http_code']);
        $this->assertFalse($called);
    }

    public function testListenerFailureReturns500WithoutLeakingDetails(): void
    {
        $controller = new CallbackController(function (): void {
            throw new RuntimeException('DB down: password=hunter2');
        });

        $r = $controller->handle('midtrans', self::midtransPayload(), ['server_key' => self::KEY], []);

        $this->assertSame('internal_error', $r['error_code']);
        $this->assertSame(500, $r['http_code']);
        $this->assertStringNotContainsString('DB down', $r['message']);

        $errorLog = end($this->logs);
        $this->assertSame('error', $errorLog[0]);
        $this->assertStringContainsString('DB down', $errorLog[2]['detail']);
    }

    public function testLogsDoNotContainSecrets(): void
    {
        $payload = self::midtransPayload();
        (new CallbackController())->handle('midtrans', $payload, ['server_key' => self::KEY], []);

        $serialized = (string) json_encode($this->logs);
        $this->assertStringContainsString('ORD-9', $serialized);
        $this->assertStringNotContainsString(self::KEY, $serialized);
        $this->assertStringNotContainsString(json_decode($payload, true)['signature_key'], $serialized);
    }
}
