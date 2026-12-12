<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;

/**
 * Integrasi Duitku melalui HTTP langsung (tanpa SDK duitkupg/duitku-php).
 *
 * SDK resmi hanya tersedia sebagai dev-master dan menonaktifkan verifikasi SSL,
 * sehingga library ini memanggil API Duitku sendiri.
 *
 * Mode:
 * - "v2"  : API inquiry (POST /webapi/api/merchant/v2/inquiry), wajib metode pembayaran.
 * - "pop" : Duitku POP (POST /api/merchant/createInvoice), pengguna memilih metode di halaman Duitku.
 */
class DuitkuGateway implements PaymentGatewayInterface
{
    private const API_URL_SANDBOX = 'https://sandbox.duitku.com';
    private const API_URL_PRODUCTION = 'https://passport.duitku.com';
    private const POP_URL_SANDBOX = 'https://api-sandbox.duitku.com';
    private const POP_URL_PRODUCTION = 'https://api-prod.duitku.com';

    /** Batas panjang field menurut dokumentasi Duitku. */
    private const MAX_LENGTH = [
        'productDetails' => 255,
        'customerVaName' => 20,
        'phoneNumber' => 20,
        'itemName' => 50,
    ];

    private string $merchantCode;
    private string $apiKey;
    private bool $sandboxMode;
    private string $returnUrl;
    private string $callbackUrl;
    private string $mode;

    public function __construct(
        ?string $merchantCode = null,
        ?string $apiKey = null,
        ?bool $sandboxMode = null,
        ?string $returnUrl = null,
        ?string $callbackUrl = null,
        ?string $mode = 'v2'
    ) {
        $this->merchantCode = $merchantCode ?? '';
        $this->apiKey = $apiKey ?? '';
        $this->sandboxMode = $sandboxMode ?? false;
        $this->returnUrl = $returnUrl ?? '';
        $this->callbackUrl = $callbackUrl ?? '';
        $this->mode = strtolower($mode ?? 'v2');
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $this->assertConfigured();

        $customer = $params['customer_details'] ?? [];
        $amount = (int) $params['amount'];
        $orderId = (string) $params['order_id'];
        $description = (string) ($params['description'] ?? 'Payment');

        $payload = [
            'paymentAmount' => $amount,
            'merchantOrderId' => $orderId,
            'productDetails' => self::limit($description, self::MAX_LENGTH['productDetails']),
            'email' => (string) ($customer['email'] ?? ''),
            'phoneNumber' => self::limit((string) ($customer['phone'] ?? ''), self::MAX_LENGTH['phoneNumber']),
            'customerVaName' => self::limit(
                trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')) ?: 'Customer',
                self::MAX_LENGTH['customerVaName']
            ),
            'callbackUrl' => (string) ($params['callback_url'] ?? $this->callbackUrl),
            'returnUrl' => (string) ($params['return_url'] ?? $this->returnUrl),
            'expiryPeriod' => (int) ($params['expiry_period'] ?? 1440),
        ];

        // item_details diteruskan apa adanya; mode POP mewajibkan itemDetails, jadi dibuat default bila kosong.
        if (!empty($params['item_details']) || $this->mode === 'pop') {
            $payload['itemDetails'] = self::itemDetails($params['item_details'] ?? null, $description, $amount);
        }

        if ($this->mode === 'pop') {
            if (!empty($params['method'])) {
                $payload['paymentMethod'] = (string) $params['method'];
            }
            $result = $this->createPopInvoice($payload);
        } else {
            if (empty($params['method'])) {
                throw new InvalidParameterException('Duitku mode v2 membutuhkan metode pembayaran (method), mis. "BC" atau "M2".');
            }
            $payload['paymentMethod'] = (string) $params['method'];
            $result = $this->createApiInquiry($payload);
        }

        if (empty($result['paymentUrl'])) {
            throw new GatewayException('Duitku Error: ' . ($result['statusMessage'] ?? $result['Message'] ?? 'paymentUrl tidak ada di respons.'));
        }

        return new PaymentResponse(
            (string) $result['paymentUrl'],
            (string) ($result['reference'] ?? $orderId),
            'PENDING',
            $result
        );
    }

    /**
     * Cek status transaksi di Duitku.
     *
     * @return array Respons Duitku (statusCode "00" = sukses, "01" = pending, "02" = gagal/expired)
     */
    public function checkStatus(string $orderId): array
    {
        $this->assertConfigured();

        return $this->post(
            $this->apiUrl() . '/webapi/api/merchant/transactionStatus',
            [
                'merchantCode' => $this->merchantCode,
                'merchantOrderId' => $orderId,
                'signature' => md5($this->merchantCode . $orderId . $this->apiKey),
            ]
        );
    }

    private function createApiInquiry(array $payload): array
    {
        $payload['merchantCode'] = $this->merchantCode;
        $payload['signature'] = md5($this->merchantCode . $payload['merchantOrderId'] . $payload['paymentAmount'] . $this->apiKey);

        return $this->post($this->apiUrl() . '/webapi/api/merchant/v2/inquiry', $payload);
    }

    private function createPopInvoice(array $payload): array
    {
        $timestamp = (string) round(microtime(true) * 1000);

        return $this->post($this->popUrl() . '/api/merchant/createInvoice', $payload, [
            'x-duitku-signature: ' . hash('sha256', $this->merchantCode . $timestamp . $this->apiKey),
            'x-duitku-timestamp: ' . $timestamp,
            'x-duitku-merchantcode: ' . $this->merchantCode,
        ]);
    }

    /**
     * @throws GatewayException
     */
    private function post(string $url, array $payload, array $headers = []): array
    {
        [$status, $body] = $this->sendRequest($url, (string) json_encode($payload), $headers);

        $data = json_decode($body, true);
        if (!is_array($data)) {
            // Raw response hanya dicatat di log server, tidak masuk pesan exception.
            error_log('[gdp-payment-gateway] Respons Duitku bukan JSON (HTTP ' . $status . '): ' . substr($body, 0, 500));

            throw new GatewayException("Respons Duitku tidak valid (HTTP {$status}).");
        }

        if ($status >= 400) {
            $message = $data['Message'] ?? $data['statusMessage'] ?? $data['message'] ?? 'Unknown error';

            throw new GatewayException("Duitku Error (HTTP {$status}): " . (is_string($message) ? $message : json_encode($message)));
        }

        return $data;
    }

    /**
     * Kirim POST JSON ke Duitku. Dapat di-override untuk pengujian.
     *
     * @param string[] $headers
     * @return array{0: int, 1: string} [HTTP status, body]
     * @throws GatewayException
     */
    protected function sendRequest(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new GatewayException('Koneksi ke Duitku gagal: ' . $error);
        }

        return [$status, (string) $response];
    }

    private function assertConfigured(): void
    {
        if (trim($this->merchantCode) === '' || trim($this->apiKey) === '') {
            throw new InvalidConfigException('Duitku merchant_code / api_key belum dikonfigurasi.');
        }
    }

    private function apiUrl(): string
    {
        return $this->sandboxMode ? self::API_URL_SANDBOX : self::API_URL_PRODUCTION;
    }

    private function popUrl(): string
    {
        return $this->sandboxMode ? self::POP_URL_SANDBOX : self::POP_URL_PRODUCTION;
    }

    /**
     * @param mixed $items
     */
    private static function itemDetails($items, string $description, int $amount): array
    {
        if (!is_array($items) || $items === []) {
            return [[
                'name' => self::limit($description, self::MAX_LENGTH['itemName']),
                'price' => $amount,
                'quantity' => 1,
            ]];
        }

        $result = [];
        foreach ($items as $item) {
            $result[] = [
                'name' => self::limit((string) ($item['name'] ?? 'Item'), self::MAX_LENGTH['itemName']),
                'price' => (int) ($item['price'] ?? 0),
                'quantity' => (int) ($item['quantity'] ?? 1),
            ];
        }

        return $result;
    }

    private static function limit(string $value, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
    }
}
