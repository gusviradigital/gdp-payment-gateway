<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use GusviraDigital\GdpPaymentGateway\Gateways\PaypalGateway;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentFactory;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Utilities\PaypalWebhookVerifier;

class PaypalController extends PaymentController
{
    public function __construct(array $config)
    {
        parent::__construct(Providers::PAYPAL, $config);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);

        $paypalParams = [
            'order_id' => $params['order_id'],
            'amount' => $params['amount'],
            'description' => $params['description'] ?? 'Payment',
            'customer_details' => $params['customer_details'] ?? [],
        ];

        if (isset($params['return_url'])) {
            $paypalParams['return_url'] = $params['return_url'];
        }
        if (isset($params['cancel_url'])) {
            $paypalParams['cancel_url'] = $params['cancel_url'];
        }

        return parent::createTransaction($paypalParams);
    }

    /**
     * Capture order setelah pembeli menyetujui pembayaran di PayPal.
     *
     * @param string $paypalOrderId Nilai ?token= pada return_url, atau resource.id dari webhook CHECKOUT.ORDER.APPROVED
     * @see PaypalGateway::captureOrder()
     */
    public function captureOrder(string $paypalOrderId): array
    {
        $gateway = PaymentFactory::create($this->provider, $this->config);
        if (!$gateway instanceof PaypalGateway) {
            throw new InvalidConfigException('Gateway PayPal tidak tersedia.');
        }

        return $gateway->captureOrder($paypalOrderId);
    }

    public function prepareTransientData(PaymentResponse $response, array $baseData): array
    {
        $data = $baseData;

        if (isset($response->paymentUrl)) {
            $data['checkout_url'] = $response->paymentUrl;
            $data['payment_url'] = $response->paymentUrl;
        }

        if (isset($response->reference)) {
            $data['paypal_order_id'] = $response->reference;
        }

        return $data;
    }

    /**
     * Membutuhkan config: client_id, client_secret, webhook_id, sandbox_mode.
     * Payload WAJIB raw body (string) karena verifikasi PayPal memakai body asli.
     *
     * Catatan: amount pada hasil callback dalam mata uang PayPal (USD), bukan IDR.
     */
    public function handleCallback($payload, array $headers = []): array
    {
        if (!is_string($payload) || $payload === '') {
            throw new InvalidPayloadException('Webhook PayPal harus diberikan sebagai raw body (string), mis. file_get_contents(\'php://input\').');
        }

        $headers = PaymentUtils::normalizeHeaders($headers);

        if (!$this->createWebhookVerifier()->verify($payload, $headers)) {
            throw new VerificationFailedException('Signature webhook PayPal tidak valid.');
        }

        $params = $this->decodePayload($payload);
        $eventType = (string) ($params['event_type'] ?? '');
        $resource = is_array($params['resource'] ?? null) ? $params['resource'] : [];
        $firstUnit = $resource['purchase_units'][0] ?? [];

        $orderId = (string) ($resource['custom_id'] ?? $firstUnit['custom_id'] ?? '');
        if ($orderId === '') {
            // Event tanpa custom_id (mis. event akun) tidak terkait pesanan; balas 200 agar tidak dikirim ulang.
            return [
                'status' => 'ignored',
                'provider' => $this->provider,
                'message' => "Event PayPal '{$eventType}' tidak memiliki custom_id.",
            ];
        }

        $amount = $resource['amount'] ?? $firstUnit['amount'] ?? [];

        return $this->callbackResult(self::mapEvent($eventType), $orderId, $amount['value'] ?? null, $params, [
            'currency' => (string) ($amount['currency_code'] ?? 'USD'),
            'reference' => isset($resource['id']) ? (string) $resource['id'] : null,
            'event_type' => $eventType,
            // Order sudah disetujui pembeli tetapi BELUM dibayar; panggil captureOrder(reference).
            'requires_capture' => $eventType === 'CHECKOUT.ORDER.APPROVED',
        ]);
    }

    protected function createWebhookVerifier(): PaypalWebhookVerifier
    {
        return new PaypalWebhookVerifier(
            (string) ($this->config['client_id'] ?? ''),
            (string) ($this->config['client_secret'] ?? ''),
            (string) ($this->config['webhook_id'] ?? ''),
            !empty($this->config['sandbox_mode'])
        );
    }

    private static function mapEvent(string $eventType): string
    {
        switch ($eventType) {
            case 'PAYMENT.CAPTURE.COMPLETED':
                return PaymentStatus::SUCCESS;

                // APPROVED bukan berarti dana diterima — order masih harus di-capture.
            case 'CHECKOUT.ORDER.APPROVED':
            case 'PAYMENT.CAPTURE.PENDING':
                return PaymentStatus::PENDING;

            case 'PAYMENT.CAPTURE.DENIED':
            case 'PAYMENT.CAPTURE.DECLINED':
            case 'CHECKOUT.PAYMENT-APPROVAL.REVERSED':
                return PaymentStatus::FAILED;

            case 'PAYMENT.CAPTURE.REFUNDED':
            case 'PAYMENT.CAPTURE.REVERSED':
                return PaymentStatus::REFUNDED;

            default:
                return PaymentStatus::UNKNOWN;
        }
    }
}
