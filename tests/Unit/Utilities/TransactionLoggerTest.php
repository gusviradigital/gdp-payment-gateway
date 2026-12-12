<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Unit\Utilities;

use GusviraDigital\GdpPaymentGateway\Utilities\TransactionLogger;
use PHPUnit\Framework\TestCase;

class TransactionLoggerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gdp-logger-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        TransactionLogger::setHandler(null);
        TransactionLogger::setLogPath(null);

        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testDisabledByDefault(): void
    {
        $this->assertFalse(TransactionLogger::isEnabled());
    }

    public function testHandlerReceivesRedactedContext(): void
    {
        $captured = [];
        TransactionLogger::setHandler(function (string $level, string $message, array $context) use (&$captured): void {
            $captured[] = compact('level', 'message', 'context');
        });

        TransactionLogger::error('xendit', 'tes', [
            'api_key' => 'xnd_live_123',
            'nested' => ['callback_token' => 't', 'card_number' => '4111'],
            'order_id' => 'A',
        ]);

        $this->assertSame('error', $captured[0]['level']);
        $this->assertSame('[REDACTED]', $captured[0]['context']['api_key']);
        $this->assertSame('[REDACTED]', $captured[0]['context']['nested']['callback_token']);
        $this->assertSame('[REDACTED]', $captured[0]['context']['nested']['card_number']);
        $this->assertSame('A', $captured[0]['context']['order_id']);
        $this->assertSame('xendit', $captured[0]['context']['provider']);
    }

    public function testFailingHandlerDoesNotBreakFlow(): void
    {
        TransactionLogger::setHandler(function (): void {
            throw new \RuntimeException('logger down');
        });

        TransactionLogger::log('midtrans', 'tes');
        $this->addToAssertionCount(1);
    }

    public function testWritesProtectedDailyFile(): void
    {
        TransactionLogger::setLogPath($this->dir);
        TransactionLogger::log('../../etc', "baris\npalsu", ['server_key' => 'rahasia']);

        $files = glob($this->dir . '/payment-*.log') ?: [];
        $this->assertCount(1, $files);
        $this->assertStringContainsString('payment-etc-', basename($files[0]), 'Nama provider harus disanitasi');

        $content = (string) file_get_contents($files[0]);
        $this->assertStringNotContainsString('rahasia', $content);
        $this->assertSame(1, substr_count(trim($content), "\n") + 1, 'Pesan tidak boleh menyisipkan baris log palsu');
        $this->assertFileExists($this->dir . '/.htaccess');
    }
}
