<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Utilities\SignatureVerifier;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;

class TripayController extends PaymentController
{
    public function __construct(array $config)
    {
        parent::__construct(Providers::TRIPAY, $config);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);

        $tripayParams = [
            'method' => $params['method'] ?? 'BRIVA',
            'order_id' => $params['order_id'],
            'amount' => $params['amount'],
            'customer_details' => $params['customer_details'] ?? [],
            'item_details' => $params['item_details'] ?? [
                [
                    'name' => $params['description'] ?? 'Payment ' . $params['order_id'],
                    'price' => $params['amount'],
                    'quantity' => 1
                ]
            ],
            'expired_time' => $params['expired_time'] ?? time() + (24 * 60 * 60),
        ];

        if (isset($params['return_url'])) {
            $tripayParams['return_url'] = $params['return_url'];
        }
        if (isset($params['callback_url'])) {
            $tripayParams['callback_url'] = $params['callback_url'];
        }
        
        return parent::createTransaction($tripayParams);
    }

    public function prepareTransientData(PaymentResponse $response, array $baseData): array
    {
        $data = $baseData;
        $payload = $response->payload;

        if (isset($payload['pay_code'])) {
            $data['payment_code'] = $payload['pay_code'];
        }
        if (isset($payload['qr_url'])) {
            $data['qr_url'] = $payload['qr_url'];
        }
        if (isset($payload['checkout_url'])) {
            $data['checkout_url'] = $payload['checkout_url'];
            $data['payment_url'] = $payload['checkout_url'];
        }
        
        return $data;
    }

    public function handleCallback($payload, array $headers = []): array
    {
        // Signature Tripay dihitung dari raw body. Payload yang sudah di-decode lalu
        // di-encode ulang tidak akan identik, jadi hanya string yang diterima.
        if (!is_string($payload) || $payload === '') {
            throw new InvalidPayloadException('Notifikasi Tripay harus diberikan sebagai raw body (string), mis. file_get_contents(\'php://input\').');
        }

        $headers = PaymentUtils::normalizeHeaders($headers);
        $privateKey = (string) ($this->config['private_key'] ?? '');

        if (!SignatureVerifier::verifyTripay($payload, $privateKey, $headers['x-callback-signature'] ?? '')) {
            throw new VerificationFailedException('Signature callback Tripay tidak valid.');
        }

        $params = $this->decodePayload($payload);

        $event = $headers['x-callback-event'] ?? '';
        if ($event !== 'payment_status') {
            return [
                'status' => 'ignored',
                'provider' => $this->provider,
                'message' => "Event Tripay '{$event}' tidak diproses.",
            ];
        }

        $orderId = (string) ($params['merchant_ref'] ?? '');
        if ($orderId === '') {
            throw new InvalidPayloadException('Payload notifikasi Tripay tidak memiliki merchant_ref.');
        }

        return $this->callbackResult(
            self::mapStatus((string) ($params['status'] ?? '')),
            $orderId,
            $params['total_amount'] ?? null,
            $params,
            ['reference' => isset($params['reference']) ? (string) $params['reference'] : null]
        );
    }

    private static function mapStatus(string $status): string
    {
        switch (strtoupper($status)) {
            case 'PAID':
                return PaymentStatus::SUCCESS;
            case 'UNPAID':
                return PaymentStatus::PENDING;
            case 'FAILED':
                return PaymentStatus::FAILED;
            case 'EXPIRED':
                return PaymentStatus::EXPIRED;
            case 'REFUND':
                return PaymentStatus::REFUNDED;
            default:
                return PaymentStatus::UNKNOWN;
        }
    }
}
