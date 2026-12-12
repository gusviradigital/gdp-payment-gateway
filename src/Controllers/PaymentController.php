<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Contracts\PaymentControllerInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentFactory;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;

abstract class PaymentController implements PaymentControllerInterface
{
    protected string $provider;
    protected array $config;

    public function __construct(string $provider, array $config = [])
    {
        $this->provider = $provider;
        $this->config = $config;
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);
        $gateway = PaymentFactory::create($this->provider, $this->config);

        return $gateway->createTransaction($params);
    }

    public function prepareTransientData(PaymentResponse $response, array $baseData): array
    {
        $transientData = array_merge($baseData, [
            'payment_url' => $response->paymentUrl,
            'status' => $response->status,
            'reference' => $response->reference,
        ]);

        if (!empty($response->actions)) {
            $transientData['actions'] = $response->actions;
        }

        return $transientData;
    }

    abstract public function handleCallback($payload, array $headers = []): array;

    /**
     * Ubah payload webhook (raw JSON, form-urlencoded, array, atau object) menjadi array.
     *
     * @param mixed $payload
     * @throws InvalidPayloadException
     */
    protected function decodePayload($payload): array
    {
        if (is_array($payload)) {
            $data = $payload;
        } elseif (is_object($payload)) {
            $data = json_decode((string) json_encode($payload), true);
        } elseif (is_string($payload) && trim($payload) !== '') {
            $data = json_decode($payload, true);
            if (!is_array($data)) {
                // Beberapa provider (mis. Duitku) mengirim application/x-www-form-urlencoded
                parse_str($payload, $data);
            }
        } else {
            $data = null;
        }

        if (!is_array($data) || empty($data)) {
            throw new InvalidPayloadException("Payload notifikasi {$this->provider} kosong atau tidak valid.");
        }

        return $data;
    }

    /**
     * Bentuk hasil callback yang seragam untuk semua provider.
     *
     * @param string     $transactionStatus Salah satu konstanta PaymentStatus
     * @param string     $orderId           ID pesanan milik aplikasi
     * @param mixed      $amount            Nominal yang dilaporkan gateway (WAJIB dicocokkan dengan pesanan)
     * @param array      $raw               Payload mentah
     * @param array      $extra             Field tambahan (currency, reference, dll)
     */
    protected function callbackResult(string $transactionStatus, string $orderId, $amount, array $raw, array $extra = []): array
    {
        return array_merge([
            'status' => 'success',
            'provider' => $this->provider,
            'transaction_status' => $transactionStatus,
            'order_id' => $orderId,
            'amount' => is_numeric($amount) ? (float) $amount : null,
            'currency' => 'IDR',
            'reference' => null,
            'raw_response' => $raw,
        ], $extra);
    }
}
