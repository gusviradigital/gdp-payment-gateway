<?php

namespace GusviraDigital\GdpPaymentGateway\Utilities;

/**
 * Logger sederhana untuk aktivitas pembayaran.
 *
 * Nonaktif secara default. Aktifkan dengan salah satu cara:
 * - TransactionLogger::setHandler(fn ($level, $message, $context) => $psrLogger->log($level, $message, $context));
 * - TransactionLogger::setLogPath('/path/di/luar/webroot/logs');
 *
 * Context yang berisi kunci rahasia (key, secret, token, signature, password, card)
 * otomatis disamarkan sebelum ditulis.
 */
class TransactionLogger
{
    private const SENSITIVE_KEY_PATTERN = '/key|secret|token|signature|password|passwd|card|cvv|authorization/i';

    private static ?string $logPath = null;

    /** @var callable|null */
    private static $handler = null;

    /**
     * Tulis log ke file harian di direktori ini. Gunakan direktori DI LUAR webroot.
     */
    public static function setLogPath(?string $path): void
    {
        if ($path === null || trim($path) === '') {
            self::$logPath = null;

            return;
        }

        $path = rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($path) && !@mkdir($path, 0750, true) && !is_dir($path)) {
            trigger_error("TransactionLogger: direktori log tidak dapat dibuat: {$path}", E_USER_WARNING);

            return;
        }

        // Lapisan perlindungan tambahan bila direktori terlanjur berada di webroot Apache.
        $htaccess = $path . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }

        self::$logPath = $path;
    }

    /**
     * Teruskan log ke logger aplikasi (mis. PSR-3). Signature: function (string $level, string $message, array $context): void
     */
    public static function setHandler(?callable $handler): void
    {
        self::$handler = $handler;
    }

    public static function isEnabled(): bool
    {
        return self::$handler !== null || self::$logPath !== null;
    }

    public static function log(string $provider, string $message, array $context = [], string $level = 'info'): void
    {
        if (!self::isEnabled()) {
            return;
        }

        $context = self::redact($context);
        $context['provider'] = $provider;

        if (self::$handler !== null) {
            try {
                (self::$handler)($level, $message, $context);
            } catch (\Throwable $e) {
                // Logging tidak boleh menggagalkan proses pembayaran.
            }
        }

        if (self::$logPath !== null) {
            $safeProvider = preg_replace('/[^a-z0-9_-]/i', '', $provider) ?: 'general';
            $logFile = self::$logPath . 'payment-' . $safeProvider . '-' . date('Y-m-d') . '.log';
            $line = sprintf(
                '[%s] %s: %s %s%s',
                date('Y-m-d H:i:s'),
                strtoupper($level),
                str_replace(["\r", "\n"], ' ', $message),
                json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                PHP_EOL
            );
            @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        }
    }

    public static function error(string $provider, string $message, array $context = []): void
    {
        self::log($provider, $message, $context, 'error');
    }

    public static function warning(string $provider, string $message, array $context = []): void
    {
        self::log($provider, $message, $context, 'warning');
    }

    private static function redact(array $context): array
    {
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY_PATTERN, $key)) {
                $context[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }
}
