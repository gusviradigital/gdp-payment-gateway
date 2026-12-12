<?php

namespace GusviraDigital\GdpPaymentGateway\Utilities;

use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use RuntimeException;

/**
 * Verifikasi webhook PayPal melalui API resmi
 * POST /v1/notifications/verify-webhook-signature.
 *
 * Mengembalikan false bila signature tidak valid. Melempar RuntimeException bila
 * PayPal tidak dapat dihubungi, agar aplikasi membalas 5xx dan PayPal mengirim ulang.
 */
class PaypalWebhookVerifier
{
    private const BASE_URL_LIVE = 'https://api-m.paypal.com';
    private const BASE_URL_SANDBOX = 'https://api-m.sandbox.paypal.com';

    private const REQUIRED_HEADERS = [
        'paypal-auth-algo',
        'paypal-cert-url',
        'paypal-transmission-id',
        'paypal-transmission-sig',
        'paypal-transmission-time',
    ];

    /** @var array<string, array{token: string, expires: int}> */
    private static array $tokenCache = [];

    private string $clientId;
    private string $clientSecret;
    private string $webhookId;
    private string $baseUrl;
    private int $timeout;

    /**
     * @throws InvalidConfigException
     */
    public function __construct(string $clientId, string $clientSecret, string $webhookId, bool $sandbox = false, int $timeout = 15)
    {
        if (trim($clientId) === '' || trim($clientSecret) === '') {
            throw new InvalidConfigException('PayPal client_id / client_secret belum dikonfigurasi; webhook tidak dapat diverifikasi.');
        }
        if (trim($webhookId) === '') {
            throw new InvalidConfigException('PayPal webhook_id belum dikonfigurasi; webhook tidak dapat diverifikasi.');
        }

        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->webhookId = $webhookId;
        $this->baseUrl = $sandbox ? self::BASE_URL_SANDBOX : self::BASE_URL_LIVE;
        $this->timeout = $timeout;
    }

    /**
     * @param string                $rawBody Raw body request persis seperti diterima
     * @param array<string, string> $headers Header yang sudah dinormalisasi (huruf kecil)
     *
     * @throws RuntimeException
     */
    public function verify(string $rawBody, array $headers): bool
    {
        foreach (self::REQUIRED_HEADERS as $header) {
            if (empty($headers[$header])) {
                return false;
            }
        }

        $certHost = (string) parse_url($headers['paypal-cert-url'], PHP_URL_HOST);
        $certScheme = (string) parse_url($headers['paypal-cert-url'], PHP_URL_SCHEME);
        if ($certScheme !== 'https' || !preg_match('/(^|\.)paypal\.com$/i', $certHost)) {
            return false;
        }

        // Body harus JSON object yang valid sebelum disisipkan apa adanya ke request verifikasi.
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded) || ltrim($rawBody)[0] !== '{') {
            return false;
        }

        $meta = (string) json_encode([
            'auth_algo' => $headers['paypal-auth-algo'],
            'cert_url' => $headers['paypal-cert-url'],
            'transmission_id' => $headers['paypal-transmission-id'],
            'transmission_sig' => $headers['paypal-transmission-sig'],
            'transmission_time' => $headers['paypal-transmission-time'],
            'webhook_id' => $this->webhookId,
        ], JSON_UNESCAPED_SLASHES);

        // webhook_event disisipkan sebagai raw body (bukan hasil re-encode) agar
        // tanda tangan PayPal tetap cocok byte per byte.
        $body = substr($meta, 0, -1) . ',"webhook_event":' . $rawBody . '}';

        [$status, $response] = $this->request(
            '/v1/notifications/verify-webhook-signature',
            $body,
            [
                'Authorization: Bearer ' . $this->getAccessToken(),
                'Content-Type: application/json',
            ]
        );

        if ($status !== 200) {
            throw new GatewayException("Verifikasi webhook PayPal gagal (HTTP {$status}).");
        }

        $data = json_decode($response, true);

        return is_array($data) && ($data['verification_status'] ?? '') === 'SUCCESS';
    }

    /**
     * @throws RuntimeException
     */
    private function getAccessToken(): string
    {
        $cacheKey = $this->baseUrl . '|' . $this->clientId;
        $cached = self::$tokenCache[$cacheKey] ?? null;
        if ($cached !== null && $cached['expires'] > time()) {
            return $cached['token'];
        }

        [$status, $response] = $this->request(
            '/v1/oauth2/token',
            'grant_type=client_credentials',
            ['Content-Type: application/x-www-form-urlencoded'],
            $this->clientId . ':' . $this->clientSecret
        );

        $data = json_decode($response, true);
        if ($status !== 200 || !is_array($data) || empty($data['access_token'])) {
            throw new GatewayException("Gagal mengambil access token PayPal (HTTP {$status}).");
        }

        self::$tokenCache[$cacheKey] = [
            'token' => (string) $data['access_token'],
            'expires' => time() + max(0, (int) ($data['expires_in'] ?? 0) - 60),
        ];

        return self::$tokenCache[$cacheKey]['token'];
    }

    /**
     * Kirim POST ke API PayPal. Dapat di-override untuk pengujian.
     *
     * @return array{0: int, 1: string} [HTTP status, body]
     * @throws RuntimeException
     */
    protected function request(string $path, string $body, array $headers, ?string $basicAuth = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($basicAuth !== null) {
            curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new GatewayException('Tidak dapat menghubungi PayPal: ' . $error);
        }

        return [$status, (string) $response];
    }
}
