<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Utilities\SignatureVerifier;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use Exception;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;

class XenditController extends PaymentController
{
    /**
     * Kode metode dari aplikasi (gaya Xendit Invoice / Tripay) → channel code Xendit.
     */
    private const CHANNEL_ALIASES = [
        'BCA_VIRTUAL_ACCOUNT' => 'BCA',
        'BNI_VIRTUAL_ACCOUNT' => 'BNI',
        'BRI_VIRTUAL_ACCOUNT' => 'BRI',
        'MANDIRI_VIRTUAL_ACCOUNT' => 'MANDIRI',
        'PERMATA_VIRTUAL_ACCOUNT' => 'PERMATA',
        'BSI_VIRTUAL_ACCOUNT' => 'BSI',
        'BJB_VIRTUAL_ACCOUNT' => 'BJB',
        'CIMB_VIRTUAL_ACCOUNT' => 'CIMB',
        'BNC_VIRTUAL_ACCOUNT' => 'BNC',
        'HANA_VIRTUAL_ACCOUNT' => 'HANA',
        'MUAMALAT_VIRTUAL_ACCOUNT' => 'MUAMALAT',
        'BSS_VIRTUAL_ACCOUNT' => 'SAHABAT_SAMPOERNA',
        'CARDS' => 'CREDIT_CARD',
        'MANDIRIVA' => 'MANDIRI',
        'BNIVA' => 'BNI',
        'BRIVA' => 'BRI',
        'PERMATAVA' => 'PERMATA',
        'BCAVA' => 'BCA',
        'CIMBVA' => 'CIMB',
        'BSIVA' => 'BSI',
    ];

    /** Field tambahan yang diteruskan apa adanya ke gateway. */
    private const FORWARDED_FIELDS = [
        'return_url',
        'token_id',
        'authentication_id',
        'card_last_four',
        'card_expiry',
        'cashtag',
    ];

    public function __construct(array $config)
    {
        parent::__construct(Providers::XENDIT, $config);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);

        $xenditParams = [
            'order_id' => $params['order_id'],
            'amount' => $params['amount'],
            'customer_details' => $params['customer_details'] ?? [],
            'description' => $params['description'] ?? 'Payment ' . $params['order_id'],
        ];

        if (isset($params['item_details'])) {
            $xenditParams['item_details'] = $params['item_details'];
        }
        
        $method = isset($params['method']) ? strtoupper((string) $params['method']) : '';
        if ($method !== '' && $method !== 'ALL' && $method !== 'XENDIT') {
            $xenditParams['payment_methods'] = [self::CHANNEL_ALIASES[$method] ?? $method];
        }

        foreach (self::FORWARDED_FIELDS as $field) {
            if (isset($params[$field])) {
                $xenditParams[$field] = $params[$field];
            }
        }

        try {
            return parent::createTransaction($xenditParams);
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'payment method choices did not match') !== false) {
                throw new GatewayException('Metode pembayaran tidak tersedia untuk akun ini.', 0, $e);
            }
            throw $e;
        }
    }

    public function handleCallback($payload, array $headers = []): array
    {
        $headers = PaymentUtils::normalizeHeaders($headers);

        // Token diverifikasi SEBELUM payload diproses. Token kosong di config = ditolak (fail-closed).
        $callbackToken = $headers['x-callback-token'] ?? '';
        $expectedToken = (string) ($this->config['callback_token'] ?? '');

        if (!SignatureVerifier::verifyXendit($callbackToken, $expectedToken)) {
            throw new VerificationFailedException('Callback token Xendit tidak valid.');
        }

        $params = $this->decodePayload($payload);

        // Webhook Payment Request (mode coreapi): {"event": "payment.succeeded", "data": {...}}
        if (isset($params['event'], $params['data']) && is_array($params['data'])) {
            $data = $params['data'];
            $orderId = (string) ($data['reference_id'] ?? '');
            if ($orderId === '') {
                throw new InvalidPayloadException('Payload notifikasi Xendit tidak memiliki reference_id.');
            }

            return $this->callbackResult(
                self::mapPaymentRequestStatus((string) ($data['status'] ?? '')),
                $orderId,
                $data['amount'] ?? null,
                $params,
                [
                    'currency' => (string) ($data['currency'] ?? 'IDR'),
                    'reference' => (string) ($data['payment_request_id'] ?? $data['id'] ?? ''),
                ]
            );
        }

        // Webhook Invoice (mode invoice)
        $orderId = (string) ($params['external_id'] ?? '');
        if ($orderId === '') {
            throw new InvalidPayloadException('Payload notifikasi Xendit tidak memiliki external_id.');
        }

        return $this->callbackResult(
            self::mapInvoiceStatus((string) ($params['status'] ?? '')),
            $orderId,
            $params['paid_amount'] ?? $params['amount'] ?? null,
            $params,
            [
                'currency' => (string) ($params['currency'] ?? 'IDR'),
                'reference' => isset($params['id']) ? (string) $params['id'] : null,
            ]
        );
    }

    private static function mapInvoiceStatus(string $status): string
    {
        switch (strtoupper($status)) {
            case 'PAID':
            case 'SETTLED':
                return PaymentStatus::SUCCESS;
            case 'PENDING':
                return PaymentStatus::PENDING;
            case 'EXPIRED':
                return PaymentStatus::EXPIRED;
            default:
                return PaymentStatus::UNKNOWN;
        }
    }

    private static function mapPaymentRequestStatus(string $status): string
    {
        switch (strtoupper($status)) {
            case 'SUCCEEDED':
                return PaymentStatus::SUCCESS;
            case 'PENDING':
            case 'AWAITING_CAPTURE':
            case 'REQUIRES_ACTION':
                return PaymentStatus::PENDING;
            case 'FAILED':
            case 'CANCELED':
                return PaymentStatus::FAILED;
            case 'EXPIRED':
                return PaymentStatus::EXPIRED;
            default:
                return PaymentStatus::UNKNOWN;
        }
    }
}
