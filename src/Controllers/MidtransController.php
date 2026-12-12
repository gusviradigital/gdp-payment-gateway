<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Gateways\MidtransCoreGateway;
use GusviraDigital\GdpPaymentGateway\Utilities\SignatureVerifier;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;

class MidtransController extends PaymentController
{
    public function __construct(array $config)
    {
        parent::__construct(Providers::MIDTRANS, $config);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        $params = PaymentUtils::validateTransactionParams($params);
        $method = strtolower((string) ($params['method'] ?? 'snap'));

        if ($method === 'snap') {
            return parent::createTransaction($params);
        }

        $core = new MidtransCoreGateway(
            $this->config['server_key'] ?? null,
            $this->config['client_key'] ?? null,
            PaymentUtils::toBool($this->config['is_production'] ?? null)
        );
        
        $program_name = $params['description'] ?? 'Payment';
        $order_id = $params['order_id'];
        $amount = $params['amount'];

        $chargeParams = [
            'payment_type' => '',
            'transaction_details' => [
                'order_id' => $order_id,
                'gross_amount' => $amount,
            ],
        ];

        if (!empty($params['customer_details']) && is_array($params['customer_details'])) {
            $chargeParams['customer_details'] = $params['customer_details'];
        }
        if (!empty($params['item_details']) && is_array($params['item_details'])) {
            $chargeParams['item_details'] = $params['item_details'];
        }

        switch ($method) {
            case 'bca':
            case 'bni':
            case 'bri':
            case 'permata':
            case 'cimb':
            case 'cimb_niaga':
            case 'danamon':
            case 'seabank':
            case 'bsi': // BSI Virtual Account
            case 'other_va': // Other Banks
                $bank_code = $method;
                
                // Normalisasi kode bank Midtrans
                if ($method === 'cimb_niaga') $bank_code = 'cimb';
                // Midtrans menggunakan BNI (atau Permata/Mandiri) untuk menerima jaringan bank lain (ALTO/Prima/ATM Bersama)
                if ($method === 'other_va') $bank_code = 'bni'; 
                
                $chargeParams['payment_type'] = ($method === 'permata') ? 'permata' : 'bank_transfer';
                if ($method !== 'permata') {
                    $chargeParams['bank_transfer'] = ['bank' => $bank_code];
                }
                break;

            case 'echannel':
                $chargeParams['payment_type'] = 'echannel';
                $chargeParams['echannel'] = [
                    'bill_info1' => 'Payment:' . substr($program_name, 0, 10),
                    'bill_info2' => 'Payment',
                ];
                break;

            case 'gopay':
                $chargeParams['payment_type'] = 'gopay';
                $chargeParams['gopay'] = [
                    'enable_callback' => true,
                    'callback_url' => $params['return_url'] ?? ($this->config['return_url'] ?? '')
                ];
                break;

            case 'shopeepay':
                $chargeParams['payment_type'] = 'shopeepay';
                $chargeParams['shopeepay'] = [
                    'callback_url' => $params['return_url'] ?? ($this->config['return_url'] ?? '')
                ];
                break;

            case 'ovo':
                $chargeParams['payment_type'] = 'ovo';
                // OVO pada Core API umumnya membutuhkan nomor HP dari objek OVO
                $phone = $params['phone'] ?? ($params['customer_details']['phone'] ?? '');
                if (!empty($phone)) {
                    $chargeParams['ovo'] = ['phone_number' => $phone];
                }
                break;

            case 'credit_card':
            case 'amex':
                // Credit Card via Core API WAJIB membutuhkan token_id yang dikirim dari frontend (Midtrans.js)
                if (empty($params['token_id'])) {
                    throw new InvalidParameterException('Pembayaran kartu kredit Midtrans membutuhkan token_id dari Midtrans.js.');
                }
                $chargeParams['payment_type'] = 'credit_card';
                $chargeParams['credit_card'] = [
                    'token_id' => (string) $params['token_id'],
                    'authentication' => true, // Mengaktifkan 3D Secure
                ];
                break;

            case 'dana':
                $chargeParams['payment_type'] = 'dana';
                break;

            case 'qris':
            case 'gopay_dynamic_qris':
            case 'gopay_static_qris':
                $chargeParams['payment_type'] = 'qris';
                
                // Mengambil acquirer secara dinamis dari $params atau $config
                $acquirer = $params['qris_acquirer'] ?? ($this->config['qris_acquirer'] ?? null);
                
                // Jika acquirer di-set, tambahkan ke payload
                if (!empty($acquirer)) {
                    $chargeParams['qris'] = ['acquirer' => $acquirer];
                }
                break;
            
            case 'akulaku':
                $chargeParams['payment_type'] = 'akulaku';
                break;
                
            case 'kredivo':
                $chargeParams['payment_type'] = 'kredivo';
                break;

            case 'indomaret':
            case 'alfamart':
                $chargeParams['payment_type'] = 'cstore';
                $chargeParams['cstore'] = [
                    'store' => $method,
                    'message' => 'Payment ' . substr($program_name, 0, 20),
                ];
                break;

            default:
                throw new InvalidParameterException("Metode pembayaran Midtrans tidak dikenali: {$method}");
        }

        $result = $core->charge($chargeParams);
        $paymentUrl = '';
        $reference = $order_id;
        $status = $result->transaction_status ?? 'pending';
        
        $actions = [];
        if (isset($result->actions)) {
            foreach ($result->actions as $action) {
                // Simpan setiap action secara asosiatif
                $actions[$action->name] = [
                    'method' => $action->method ?? 'GET',
                    'url'    => $action->url
                ];

                // Prioritas penentuan paymentUrl utama berdasarkan metode yang dipilih
                if ($method === 'gopay') {
                    // Untuk GoPay biasa, utamakan deeplink-redirect agar langsung membuka aplikasi
                    if ($action->name === 'deeplink-redirect') {
                        $paymentUrl = $action->url;
                    } elseif (empty($paymentUrl) && in_array($action->name, ['generate-qr-code-v2', 'generate-qr-code'])) {
                        $paymentUrl = $action->url;
                    }
                } else {
                    // Untuk metode QRIS (gopay_dynamic_qris, qris, dll), utamakan QR Code
                    if ($action->name === 'generate-qr-code-v2' || $action->name === 'generate-qr-code') {
                        // generate-qr-code-v2 lebih direkomendasikan jika tersedia
                        if ($action->name === 'generate-qr-code-v2' || empty($paymentUrl)) {
                            $paymentUrl = $action->url;
                        }
                    } elseif (empty($paymentUrl) && $action->name === 'deeplink-redirect') {
                        $paymentUrl = $action->url;
                    }
                }
            }
        }
        
        return new PaymentResponse($paymentUrl, $reference, $status, (array) $result, $actions);
    }

    public function handleCallback($payload, array $headers = []): array
    {
        $params = $this->decodePayload($payload);

        $orderId = (string) ($params['order_id'] ?? '');
        $statusCode = (string) ($params['status_code'] ?? '');
        $grossAmount = (string) ($params['gross_amount'] ?? '');
        $signatureKey = (string) ($params['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            throw new InvalidPayloadException('Payload notifikasi Midtrans tidak lengkap.');
        }

        $serverKey = (string) ($this->config['server_key'] ?? '');

        // gross_amount ikut ditandatangani, sehingga nominal di hasil callback dapat dipercaya.
        if (!SignatureVerifier::verifyMidtrans($orderId, $statusCode, $grossAmount, $serverKey, $signatureKey)) {
            throw new VerificationFailedException('Signature notifikasi Midtrans tidak valid.');
        }

        $status = self::mapStatus(
            (string) ($params['transaction_status'] ?? ''),
            (string) ($params['fraud_status'] ?? '')
        );

        return $this->callbackResult($status, $orderId, $grossAmount, $params, [
            'currency' => (string) ($params['currency'] ?? 'IDR'),
            'reference' => isset($params['transaction_id']) ? (string) $params['transaction_id'] : null,
        ]);
    }

    /**
     * @see https://docs.midtrans.com/docs/https-notification-webhooks
     */
    private static function mapStatus(string $transactionStatus, string $fraudStatus): string
    {
        switch ($transactionStatus) {
            case 'capture':
                // Kartu kredit: capture dengan fraud_status "challenge" masih harus direview manual.
                if ($fraudStatus === 'challenge') {
                    return PaymentStatus::PENDING;
                }
                if ($fraudStatus === 'deny') {
                    return PaymentStatus::FAILED;
                }
                return PaymentStatus::SUCCESS;

            case 'settlement':
                return $fraudStatus === 'deny' ? PaymentStatus::FAILED : PaymentStatus::SUCCESS;

            case 'pending':
            case 'authorize':
                return PaymentStatus::PENDING;

            case 'deny':
            case 'cancel':
            case 'failure':
                return PaymentStatus::FAILED;

            case 'expire':
                return PaymentStatus::EXPIRED;

            case 'refund':
            case 'partial_refund':
            case 'chargeback':
            case 'partial_chargeback':
                return PaymentStatus::REFUNDED;

            default:
                return PaymentStatus::UNKNOWN;
        }
    }

    public function prepareTransientData(PaymentResponse $response, array $baseData): array
    {
        $data = parent::prepareTransientData($response, $baseData);
        
        // Ekstrak qr_string dari payload jika ada (misal untuk QRIS AirPay Shopee)
        if (!empty($response->payload['qr_string'])) {
            $data['qr_string'] = $response->payload['qr_string'];
        }

        return $data;
    }
}
