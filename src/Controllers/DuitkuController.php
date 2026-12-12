<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Utilities\SignatureVerifier;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;

class DuitkuController extends PaymentController
{
    public function __construct(array $config)
    {
        parent::__construct(Providers::DUITKU, $config);
    }
 
    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);

        $duitkuParams = [
            'order_id' => $params['order_id'],
            'amount' => $params['amount'],
            'method' => strtoupper($params['method'] ?? ''),
            'customer_details' => $params['customer_details'] ?? [],
            'description' => $params['description'] ?? 'Payment ' . $params['order_id'],
        ];
        
        if (isset($params['return_url'])) {
            $duitkuParams['return_url'] = $params['return_url'];
        }
        if (isset($params['callback_url'])) {
            $duitkuParams['callback_url'] = $params['callback_url'];
        }
        
        return parent::createTransaction($duitkuParams);
    }

    public function prepareTransientData(PaymentResponse $response, array $baseData): array
    {
        $data = $baseData;
        $payload = $response->payload;
        
        if (isset($payload['va_number'])) {
             $data['va_number'] = $payload['va_number'];
        }
        if (isset($payload['qr_string'])) {
             $data['qr_url'] = $payload['qr_string']; 
        }
        if (isset($payload['paymentUrl'])) {
            $data['checkout_url'] = $payload['paymentUrl'];
            $data['payment_url'] = $payload['paymentUrl'];
        }
        
        return $data;
    }

    /**
     * Duitku mengirim callback sebagai application/x-www-form-urlencoded.
     * Payload boleh berupa raw body (string) atau $_POST (array).
     */
    public function handleCallback($payload, array $headers = []): array
    {
        $params = $this->decodePayload($payload);

        $merchantCode = (string) ($this->config['merchant_code'] ?? '');
        $apiKey = (string) ($this->config['api_key'] ?? '');

        $amount = (string) ($params['amount'] ?? '');
        $merchantOrderId = (string) ($params['merchantOrderId'] ?? '');
        $signature = (string) ($params['signature'] ?? '');

        if ($merchantOrderId === '' || $amount === '' || $signature === '') {
            throw new InvalidPayloadException('Payload notifikasi Duitku tidak lengkap.');
        }

        // amount ikut ditandatangani, sehingga nominal di hasil callback dapat dipercaya.
        if (!SignatureVerifier::verifyDuitku($merchantCode, $amount, $merchantOrderId, $apiKey, $signature)) {
            throw new VerificationFailedException('Signature notifikasi Duitku tidak valid.');
        }

        if (isset($params['merchantCode']) && !hash_equals($merchantCode, (string) $params['merchantCode'])) {
            throw new VerificationFailedException('merchantCode notifikasi Duitku tidak sesuai.');
        }

        switch ((string) ($params['resultCode'] ?? '')) {
            case '00':
                $status = PaymentStatus::SUCCESS;
                break;
            case '01':
                $status = PaymentStatus::FAILED;
                break;
            default:
                $status = PaymentStatus::UNKNOWN;
        }

        return $this->callbackResult($status, $merchantOrderId, $amount, $params, [
            'reference' => isset($params['reference']) ? (string) $params['reference'] : null,
        ]);
    }
}
