<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use Exception;
use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use RuntimeException;
use Xendit\Configuration;
use Xendit\Invoice\CreateInvoiceRequest;
use Xendit\Invoice\Invoice;
use Xendit\Invoice\InvoiceApi;
use Xendit\PaymentRequest\PaymentRequestApi;
use Xendit\PaymentRequest\PaymentRequestParameters;

class XenditGateway implements PaymentGatewayInterface
{
    private const API_BASE_URL = 'https://api.xendit.co';

    private const EWALLETS = ['GOPAY', 'GOPAY_RECURRING', 'OVO', 'DANA', 'LINKAJA', 'SHOPEEPAY', 'ASTRAPAY', 'JENIUSPAY'];
    private const QR_CODES = ['QRIS'];
    private const RETAIL = ['ALFAMART', 'INDOMARET'];
    private const CARDS = ['CREDIT_CARD'];
    private const PAYLATERS = ['KREDIVO', 'AKULAKU', 'UANGME', 'INDODANA'];
    private const DIRECT_DEBITS = ['BRI_DIRECT_DEBIT', 'DD_BRI', 'DD_MANDIRI', 'MANDIRI_DIRECT_DEBIT', 'BRI_EPAY'];

    /** Action Xendit yang diarahkan ke halaman/aplikasi pembayaran. */
    private const REDIRECT_ACTIONS = ['AUTH', 'PRESENT', 'REDIRECT', 'MOBILE_WEB_CHECKOUT', 'MOBILE_DEEPLINK', 'DESKTOP_WEB_CHECKOUT', 'WEB_CHECKOUT'];

    private string $apiKey;
    private string $returnUrl;
    private string $mode;
    private string $siteUrl;
    private string $itemCategory;
    private string $itemType;

    /**
     * @param array{site_url?: string, item_category?: string, item_type?: string} $options
     *        site_url      URL toko/aplikasi, dipakai sebagai URL item (beberapa paylater mewajibkannya)
     *        item_category Kategori default item (default: "General")
     *        item_type     Tipe default item (default: "DIGITAL")
     */
    public function __construct(?string $apiKey = null, ?string $returnUrl = null, string $mode = 'invoice', array $options = [])
    {
        $this->apiKey = $apiKey ?? '';
        $this->returnUrl = $returnUrl ?? '';
        $this->mode = strtolower($mode);
        $this->siteUrl = (string) ($options['site_url'] ?? '');
        $this->itemCategory = (string) ($options['item_category'] ?? 'General');
        $this->itemType = (string) ($options['item_type'] ?? 'DIGITAL');
    }

    /**
     * Xendit SDK menyimpan API key secara global (static), jadi selalu diset ulang
     * tepat sebelum memanggil API agar tidak tertukar antar instance.
     */
    private function configure(): void
    {
        if (trim($this->apiKey) === '') {
            throw new InvalidConfigException('Xendit api_key belum dikonfigurasi.');
        }
        Configuration::setXenditKey($this->apiKey);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        if ($this->mode === 'coreapi') {
            return $this->createCoreApiTransaction($params);
        }

        try {
            $this->configure();
            $apiInstance = new InvoiceApi();

            $invoiceArgs = [
                'external_id' => (string) $params['order_id'],
                'amount' => (float) $params['amount'],
                'description' => $params['description'] ?? 'Payment for Order ' . $params['order_id'],
                'invoice_duration' => 86400,
                'currency' => 'IDR',
            ];

            if (!empty($params['customer_details']['email'])) {
                $invoiceArgs['payer_email'] = $params['customer_details']['email'];
            }

            $returnUrl = $params['return_url'] ?? $this->returnUrl;
            if (!empty($returnUrl)) {
                $invoiceArgs['success_redirect_url'] = $returnUrl;
                $invoiceArgs['failure_redirect_url'] = $returnUrl;
            }

            $createInvoiceRequest = new CreateInvoiceRequest($invoiceArgs);

            if (!empty($params['payment_methods']) && is_array($params['payment_methods'])) {
                $createInvoiceRequest->setPaymentMethods($params['payment_methods']);
            }

            $result = $apiInstance->createInvoice($createInvoiceRequest);

            return new PaymentResponse(
                (string) $result->getInvoiceUrl(),
                (string) $result->getExternalId(),
                (string) $result->getStatus(),
                json_decode((string) json_encode($result), true) ?: []
            );
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Gagal membuat transaksi Xendit: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Ambil invoice berdasarkan order_id (external_id). null bila tidak ditemukan atau gagal.
     */
    public function checkStatus(string $orderId): ?Invoice
    {
        try {
            $this->configure();
            $result = (new InvoiceApi())->getInvoices(null, $orderId);

            return count($result) > 0 ? $result[0] : null;
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            error_log('[gdp-payment-gateway] Xendit checkStatus gagal: ' . $e->getMessage());

            return null;
        }
    }

    private function createCoreApiTransaction(array $params): PaymentResponse
    {
        try {
            $this->configure();

            $methodCode = strtoupper((string) ($params['payment_methods'][0] ?? ''));
            if ($methodCode === '') {
                throw new InvalidParameterException('Mode coreapi Xendit membutuhkan metode pembayaran spesifik.');
            }

            $type = self::resolveMethodType($methodCode);
            $returnUrl = $params['return_url'] ?? $this->returnUrl;
            $customer = $params['customer_details'] ?? [];
            $customerName = self::customerName($customer);

            $paymentMethod = [
                'type' => $type,
                'reusability' => 'ONE_TIME_USE',
                'reference_id' => (string) $params['order_id'],
            ];

            switch ($type) {
                case 'VIRTUAL_ACCOUNT':
                    $paymentMethod['virtual_account'] = [
                        'channel_code' => $methodCode,
                        'channel_properties' => ['customer_name' => $customerName],
                    ];
                    break;

                case 'EWALLET':
                    $ewalletProps = [
                        'success_return_url' => $returnUrl,
                        'failure_return_url' => $returnUrl,
                        'cancel_return_url' => $returnUrl,
                    ];
                    if (!empty($customer['phone'])) {
                        $ewalletProps['mobile_number'] = $customer['phone'];
                    }
                    if ($methodCode === 'JENIUSPAY') {
                        if (empty($params['cashtag'])) {
                            throw new InvalidParameterException('Transaksi Jenius Pay membutuhkan cashtag.');
                        }
                        $ewalletProps['cashtag'] = $params['cashtag'];
                    }
                    $paymentMethod['ewallet'] = [
                        'channel_code' => $methodCode,
                        'channel_properties' => $ewalletProps,
                    ];
                    break;

                case 'QR_CODE':
                    $paymentMethod['qr_code'] = ['channel_code' => $methodCode];
                    break;

                case 'OVER_THE_COUNTER':
                    $paymentMethod['over_the_counter'] = [
                        'channel_code' => $methodCode,
                        'channel_properties' => ['customer_name' => $customerName],
                    ];
                    break;

                case 'CARD':
                    if (empty($params['token_id'])) {
                        throw new InvalidParameterException('Transaksi kartu kredit/debit membutuhkan token_id. Pastikan Xendit.js terpasang pada frontend.');
                    }
                    $paymentMethod['card'] = [
                        'channel_properties' => [
                            'success_return_url' => $returnUrl,
                            'failure_return_url' => $returnUrl,
                        ],
                        'card_information' => ['token_id' => $params['token_id']],
                    ];
                    break;

                case 'PAYLATER':
                    $paymentMethod['paylater'] = [
                        'channel_code' => $methodCode,
                        'channel_properties' => [
                            'success_return_url' => $returnUrl,
                            'failure_return_url' => $returnUrl,
                        ],
                    ];
                    break;

                case 'DIRECT_DEBIT':
                    $paymentMethod['direct_debit'] = self::directDebitMethod($methodCode, $params, $returnUrl);
                    break;
            }

            $request = [
                'reference_id' => (string) $params['order_id'],
                'amount' => (float) $params['amount'],
                'currency' => 'IDR',
                'payment_method' => $paymentMethod,
                'customer' => self::customerPayload($params['order_id'], $customer, $customerName),
            ];

            // Items diperlukan oleh beberapa paylater (mis. validasi Kredivo)
            if (!empty($params['item_details']) && is_array($params['item_details'])) {
                $request['items'] = $this->itemsPayload($params['item_details']);
            }

            // Idempotency: retry dengan order_id yang sama tidak membuat tagihan ganda.
            $idempotencyKey = 'gdp-' . $params['order_id'];

            if ($type === 'PAYLATER') {
                // Xendit SDK v7 belum memiliki tipe PAYLATER pada PaymentMethodType,
                // sehingga deserialisasi respons gagal. Gunakan HTTP langsung.
                $result = $this->postJson('/payment_requests', $request, $idempotencyKey);
            } else {
                $response = (new PaymentRequestApi())->createPaymentRequest(
                    $idempotencyKey,
                    null,
                    null,
                    new PaymentRequestParameters($request)
                );
                $result = json_decode((string) json_encode($response), true) ?: [];
            }

            return $this->toPaymentResponse($result);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Gagal membuat transaksi Xendit Core API: ' . $e->getMessage(), 0, $e);
        }
    }

    private static function resolveMethodType(string $methodCode): string
    {
        if (in_array($methodCode, self::EWALLETS, true)) {
            return 'EWALLET';
        }
        if (in_array($methodCode, self::QR_CODES, true)) {
            return 'QR_CODE';
        }
        if (in_array($methodCode, self::RETAIL, true)) {
            return 'OVER_THE_COUNTER';
        }
        if (in_array($methodCode, self::CARDS, true)) {
            return 'CARD';
        }
        if (in_array($methodCode, self::PAYLATERS, true)) {
            return 'PAYLATER';
        }
        if (in_array($methodCode, self::DIRECT_DEBITS, true)) {
            return 'DIRECT_DEBIT';
        }

        return 'VIRTUAL_ACCOUNT';
    }

    private static function directDebitMethod(string $methodCode, array $params, string $returnUrl): array
    {
        $customer = $params['customer_details'] ?? [];
        if (empty($customer['email']) || empty($customer['phone'])) {
            throw new InvalidParameterException('Direct Debit membutuhkan email dan nomor HP pelanggan.');
        }

        $channelCode = $methodCode;
        if (in_array($methodCode, ['BRI_DIRECT_DEBIT', 'DD_BRI'], true)) {
            $channelCode = 'BRI';
        } elseif (in_array($methodCode, ['MANDIRI_DIRECT_DEBIT', 'DD_MANDIRI'], true)) {
            $channelCode = 'MANDIRI';
        }

        $channelProps = [
            'success_return_url' => $returnUrl,
            'failure_return_url' => $returnUrl,
            'email' => $customer['email'],
            'mobile_number' => $customer['phone'],
        ];

        if ($channelCode === 'BRI') {
            if (empty($params['card_last_four']) || empty($params['card_expiry'])) {
                throw new InvalidParameterException('BRI Direct Debit membutuhkan 4 digit terakhir kartu dan masa berlaku (MM/YY).');
            }
            $channelProps['card_last_four'] = $params['card_last_four'];
            $channelProps['card_expiry'] = $params['card_expiry'];
        }

        return [
            'channel_code' => $channelCode,
            'channel_properties' => $channelProps,
        ];
    }

    private static function customerName(array $customer): string
    {
        $name = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));

        return $name !== '' ? $name : 'Customer';
    }

    private static function customerPayload(string $orderId, array $customer, string $customerName): array
    {
        $payload = [
            'reference_id' => 'cust_' . $orderId,
            'type' => 'INDIVIDUAL',
            'individual_detail' => [
                'given_names' => $customer['first_name'] ?? $customerName,
            ],
        ];
        if (!empty($customer['last_name'])) {
            $payload['individual_detail']['surname'] = $customer['last_name'];
        }
        if (!empty($customer['email'])) {
            $payload['email'] = $customer['email'];
        }
        if (!empty($customer['phone'])) {
            $payload['mobile_number'] = $customer['phone'];
        }

        return $payload;
    }

    private function itemsPayload(array $itemDetails): array
    {
        $items = [];
        foreach (array_values($itemDetails) as $i => $item) {
            $row = [
                'reference_id' => (string) ($item['id'] ?? 'item-' . ($i + 1)),
                'name' => (string) ($item['name'] ?? 'Item'),
                'category' => (string) ($item['category'] ?? $this->itemCategory),
                'price' => (float) ($item['price'] ?? 0),
                'quantity' => (float) ($item['quantity'] ?? 1),
                'type' => (string) ($item['type'] ?? $this->itemType),
            ];
            $url = $item['url'] ?? $this->siteUrl;
            if (!empty($url)) {
                $row['url'] = (string) $url;
            }
            $items[] = $row;
        }

        return $items;
    }

    /**
     * Ubah respons Payment Request menjadi PaymentResponse dengan format action
     * yang sama dengan Midtrans (generate-qr-code / deeplink-redirect).
     */
    private function toPaymentResponse(array $result): PaymentResponse
    {
        $vaNumber = $result['payment_method']['virtual_account']['channel_properties']['virtual_account_number'] ?? null;
        if ($vaNumber !== null) {
            $result['va_numbers'] = [[
                'bank' => strtolower((string) ($result['payment_method']['virtual_account']['channel_code'] ?? '')),
                'va_number' => $vaNumber,
            ]];
        }

        $paymentUrl = '';
        $normalizedActions = [];
        foreach ($result['actions'] ?? [] as $action) {
            $actionType = $action['action'] ?? '';
            $url = (string) ($action['url'] ?? '');

            if ($actionType === 'QR_CODE') {
                $normalizedActions[] = ['name' => 'generate-qr-code', 'url' => $url];
            } elseif (in_array($actionType, self::REDIRECT_ACTIONS, true)) {
                $normalizedActions[] = ['name' => 'deeplink-redirect', 'url' => $url];
            } else {
                continue;
            }

            if ($paymentUrl === '') {
                $paymentUrl = $url;
            }
        }
        if ($normalizedActions) {
            $result['actions'] = array_merge($result['actions'], $normalizedActions);
        }

        // paymentUrl berisi URL untuk QRIS/E-Wallet/Paylater, atau string kosong untuk VA
        return new PaymentResponse(
            $paymentUrl,
            (string) ($result['id'] ?? ''),
            (string) ($result['status'] ?? ''),
            $result
        );
    }

    /**
     * @throws RuntimeException
     */
    private function postJson(string $path, array $body, string $idempotencyKey): array
    {
        $ch = curl_init(self::API_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Idempotency-key: ' . $idempotencyKey,
            ],
            CURLOPT_USERPWD => $this->apiKey . ':',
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
            throw new GatewayException('Koneksi ke Xendit gagal: ' . $error);
        }

        $data = json_decode((string) $response, true);
        if ($status >= 400 || !is_array($data)) {
            $message = is_array($data) ? ($data['message'] ?? $data['error_code'] ?? 'Unknown error') : 'Respons tidak valid';

            throw new GatewayException("Xendit API error (HTTP {$status}): {$message}");
        }

        return $data;
    }
}
