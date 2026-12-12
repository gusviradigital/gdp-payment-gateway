<?php

namespace GusviraDigital\GdpPaymentGateway\Utilities;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Support\ConfigCache;
use GusviraDigital\GdpPaymentGateway\Support\Providers;

class PaymentUtils
{
    /**
     * Separator used for prefix-provider format.
     */
    public const SEPARATOR = '-';

    /**
     * @deprecated Gunakan Providers::names().
     */
    public const PROVIDERS = [
        Providers::MIDTRANS,
        Providers::XENDIT,
        Providers::TRIPAY,
        Providers::DUITKU,
        Providers::MANUAL,
        Providers::PAYPAL,
    ];

    /**
     * Add prefix to payment method identifier.
     *
     * @param string $provider
     * @param string $method
     * @return string
     */
    public static function addPrefix(string $provider, string $method): string
    {
        return strtolower($provider . self::SEPARATOR . $method);
    }

    /**
     * Parse prefixed payment method identifier.
     *
     * @param string $prefixedIdentifier
     * @return array{provider: string, method: string}|null
     */
    public static function parse(string $prefixedIdentifier): ?array
    {
        if (strpos($prefixedIdentifier, self::SEPARATOR) === false) {
            if (Providers::isSupported($prefixedIdentifier)) {
                return [
                    'provider' => strtolower($prefixedIdentifier),
                    'method' => 'all',
                ];
            }

            return null;
        }

        $parts = explode(self::SEPARATOR, $prefixedIdentifier, 2);
        $provider = strtolower($parts[0]);
        $method = strtolower($parts[1]);

        if (!Providers::isSupported($provider)) {
            return null;
        }

        return [
            'provider' => $provider,
            'method' => $method,
        ];
    }

    /**
     * Validate if a payment identifier has a valid prefix format.
     *
     * @param string $identifier
     * @return bool
     */
    public static function isValid(string $identifier): bool
    {
        return self::parse($identifier) !== null;
    }

    /**
     * Remove prefix and return only the method code.
     *
     * @param string $prefixedIdentifier
     * @return string
     */
    public static function removePrefix(string $prefixedIdentifier): string
    {
        $parsed = self::parse($prefixedIdentifier);

        return $parsed ? $parsed['method'] : $prefixedIdentifier;
    }

    /**
     * Get provider from prefixed identifier.
     *
     * @param string $prefixedIdentifier
     * @return string|null
     */
    public static function getProvider(string $prefixedIdentifier): ?string
    {
        $parsed = self::parse($prefixedIdentifier);

        return $parsed ? $parsed['provider'] : null;
    }

    /**
     * Validasi dan normalisasi parameter dasar transaksi.
     *
     * - order_id: 1–50 karakter, hanya huruf, angka, dan . _ ~ -
     *   (subset aman yang diterima semua gateway).
     * - amount: bilangan bulat positif dalam Rupiah. Nilai pecahan ditolak,
     *   bukan dibulatkan diam-diam.
     *
     * @throws InvalidParameterException
     */
    public static function validateTransactionParams(array $params): array
    {
        $orderId = $params['order_id'] ?? null;
        if (!is_scalar($orderId) || !preg_match('/^[A-Za-z0-9._~\-]{1,50}$/', (string) $orderId)) {
            throw new InvalidParameterException('order_id wajib diisi (1-50 karakter: huruf, angka, titik, garis bawah, tilde, atau tanda hubung).');
        }

        $amount = $params['amount'] ?? null;
        if (!is_numeric($amount) || (float) $amount <= 0 || floor((float) $amount) != (float) $amount) {
            throw new InvalidParameterException('amount wajib berupa bilangan bulat positif (Rupiah).');
        }

        $params['order_id'] = (string) $orderId;
        $params['amount'] = (int) $amount;

        return $params;
    }

    /**
     * Ubah nilai config menjadi boolean. Nilai dari database/.env sering berupa string,
     * dan (bool) "false" bernilai true — fungsi ini menangani "1/0", "true/false", "on/off", "yes/no".
     *
     * @param mixed $value
     */
    public static function toBool($value): ?bool
    {
        if ($value === null || is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /**
     * Normalisasi header HTTP: nama header menjadi huruf kecil dengan tanda hubung.
     *
     * Menerima hasil getallheaders() ("X-Callback-Token"), header framework
     * (nilai berupa array), maupun $_SERVER ("HTTP_X_CALLBACK_TOKEN").
     *
     * @param array<int|string, mixed> $headers
     * @return array<string, string>
     */
    public static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name)) {
                continue;
            }

            $name = strtolower(trim($name));
            if (strpos($name, 'http_') === 0) {
                $name = substr($name, 5);
            }
            $name = str_replace('_', '-', $name);

            if (is_array($value)) {
                $value = reset($value);
            }
            if (!is_scalar($value)) {
                continue;
            }

            $normalized[$name] = trim((string) $value);
        }

        return $normalized;
    }

    /**
     * Ambil header request saat ini (fallback ke $_SERVER bila getallheaders() tidak tersedia).
     *
     * @return array<string, string>
     */
    public static function getRequestHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                return self::normalizeHeaders($headers);
            }
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && strpos($key, 'HTTP_') === 0) {
                $headers[$key] = $value;
            }
        }

        return self::normalizeHeaders($headers);
    }

    /**
     * Ambil IP klien.
     *
     * Header proxy (CF-Connecting-IP, X-Forwarded-For) mudah dipalsukan oleh klien,
     * jadi hanya dipercaya bila REMOTE_ADDR termasuk dalam $trustedProxies
     * (mis. IP load balancer Anda, atau daftar IP Cloudflare).
     *
     * @param string[] $trustedProxies Daftar IP proxy tepercaya
     */
    public static function getClientIp(array $trustedProxies = []): string
    {
        $remoteAddr = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';

        if ($remoteAddr !== '' && in_array($remoteAddr, $trustedProxies, true)) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                if (empty($_SERVER[$header])) {
                    continue;
                }
                // X-Forwarded-For: client, proxy1, proxy2 — ambil IP valid paling kiri.
                foreach (explode(',', (string) $_SERVER[$header]) as $candidate) {
                    $candidate = trim($candidate);
                    if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                        return $candidate;
                    }
                }
            }
        }

        return filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false ? $remoteAddr : 'unknown';
    }

    /**
     * Get dynamic USD to IDR exchange rate.
     * Uses open.er-api.com and caches the result for 12 hours.
     *
     * @return float Exchange rate (e.g., 15500.0)
     */
    public static function getUsdExchangeRate(float $fallbackRate = 16000.0): float
    {
        $cacheKey = 'usd_idr_rate';
        $cachedRate = ConfigCache::get($cacheKey);

        if (is_numeric($cachedRate) && self::isSaneUsdRate((float) $cachedRate)) {
            return (float) $cachedRate;
        }

        $ch = curl_init('https://open.er-api.com/v6/latest/USD');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && is_string($body)) {
            $data = json_decode($body, true);
            $rate = isset($data['rates']['IDR']) && is_numeric($data['rates']['IDR'])
                ? (float) $data['rates']['IDR']
                : 0.0;

            // Nilai di luar rentang wajar (mis. respons rusak/dimanipulasi) diabaikan.
            if (self::isSaneUsdRate($rate)) {
                ConfigCache::set($cacheKey, $rate, 12 * 3600);

                return $rate;
            }
        }

        return $fallbackRate;
    }

    /**
     * Batas kewajaran kurs USD→IDR untuk menolak data kurs yang jelas salah.
     */
    public static function isSaneUsdRate(float $rate): bool
    {
        return $rate >= 5000 && $rate <= 50000;
    }
}
