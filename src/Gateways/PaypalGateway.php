<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use Exception;
use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use PaypalServerSdkLib\Authentication\ClientCredentialsAuthCredentialsBuilder;
use PaypalServerSdkLib\Environment;
use PaypalServerSdkLib\Models\Builders\AmountWithBreakdownBuilder;
use PaypalServerSdkLib\Models\Builders\OrderApplicationContextBuilder;
use PaypalServerSdkLib\Models\Builders\OrderRequestBuilder;
use PaypalServerSdkLib\Models\Builders\PurchaseUnitRequestBuilder;
use PaypalServerSdkLib\Models\CheckoutPaymentIntent;
use PaypalServerSdkLib\PaypalServerSdkClient;
use PaypalServerSdkLib\PaypalServerSdkClientBuilder;

class PaypalGateway implements PaymentGatewayInterface
{
    private PaypalServerSdkClient $client;
    private string $returnUrl;
    private string $cancelUrl;
    private string $appName;
    private ?float $exchangeRate;

    /**
     * @param float|null $exchangeRate Kurs tetap USD→IDR. null = ambil kurs otomatis (cache 12 jam).
     */
    public function __construct(?string $clientId = null, ?string $clientSecret = null, ?bool $isSandbox = null, ?string $returnUrl = null, ?string $cancelUrl = null, ?string $appName = null, ?float $exchangeRate = null)
    {
        if ($exchangeRate !== null && !PaymentUtils::isSaneUsdRate($exchangeRate)) {
            throw new InvalidConfigException('Kurs PayPal (exchange_rate) di luar rentang wajar.');
        }
        $this->exchangeRate = $exchangeRate;

        $clientId = $clientId ?? '';
        $clientSecret = $clientSecret ?? '';
        $isSandbox = $isSandbox ?? false;
        $this->returnUrl = $returnUrl ?? '';
        $this->cancelUrl = $cancelUrl ?? '';
        $this->appName = $appName ?? 'Payment Gateway';

        if (empty($clientId) || empty($clientSecret)) {
            throw new InvalidConfigException('Kredensial PayPal (Client ID / Secret) belum dikonfigurasi.');
        }

        $environment = $isSandbox ? Environment::SANDBOX : Environment::PRODUCTION;

        $this->client = PaypalServerSdkClientBuilder::init()
            ->clientCredentialsAuthCredentials(
                ClientCredentialsAuthCredentialsBuilder::init($clientId, $clientSecret)
            )
            ->environment($environment)
            ->build();
    }

    public function createTransaction(array $params): PaymentResponse
    {
        try {
            $exchangeRate = $this->exchangeRate ?? PaymentUtils::getUsdExchangeRate();
            $idrAmount = (float) $params['amount'];
            $usdAmount = round($idrAmount / $exchangeRate, 2);

            if ($usdAmount < 0.01) {
                throw new InvalidParameterException('Nominal terlalu kecil untuk dibayar dengan PayPal.');
            }
            $usdValue = number_format($usdAmount, 2, '.', '');

            $returnUrl = $params['return_url'] ?? $this->returnUrl;
            $cancelUrl = $params['cancel_url'] ?? $this->cancelUrl;

            $ordersController = $this->client->getOrdersController();

            $applicationContext = OrderApplicationContextBuilder::init()
                ->cancelUrl($cancelUrl)
                ->returnUrl($returnUrl)
                ->brandName($this->appName)
                ->userAction('PAY_NOW')
                ->build();

            $amountBreakdown = AmountWithBreakdownBuilder::init('USD', $usdValue)->build();

            $purchaseUnit = PurchaseUnitRequestBuilder::init($amountBreakdown)
                ->referenceId((string) $params['order_id'])
                ->customId((string) $params['order_id'])
                ->description($params['description'] ?? 'Payment')
                ->build();

            $orderRequest = OrderRequestBuilder::init(CheckoutPaymentIntent::CAPTURE, [$purchaseUnit])
                ->applicationContext($applicationContext)
                ->build();

            $collect = [
                'body' => $orderRequest,
                'prefer' => 'return=representation',
            ];

            $apiResponse = $ordersController->createOrder($collect);

            $statusCode = $apiResponse->getStatusCode();
            if ($statusCode !== 201 && $statusCode !== 200) {
                throw new GatewayException('Gagal membuat Order PayPal. Status code: ' . $statusCode);
            }

            $order = $apiResponse->getResult();

            $checkoutUrl = '';
            $links = $order->getLinks();
            if ($links) {
                foreach ($links as $link) {
                    if ($link->getRel() === 'approve') {
                        $checkoutUrl = $link->getHref();
                        break;
                    }
                }
            }

            if (empty($checkoutUrl)) {
                throw new GatewayException('Tidak dapat menemukan URL Approve PayPal.');
            }

            $orderArray = json_decode((string) json_encode($order), true) ?: [];

            // Simpan nilai ini di pesanan Anda: webhook PayPal melaporkan nominal dalam USD.
            $orderArray['converted_amount'] = [
                'currency' => 'USD',
                'value' => $usdValue,
                'exchange_rate' => $exchangeRate,
                'original_amount' => $idrAmount,
                'original_currency' => 'IDR',
            ];

            return new PaymentResponse(
                $checkoutUrl,
                (string) $order->getId(),
                'PENDING',
                $orderArray
            );

        } catch (PaymentExceptionInterface $e) {

            throw $e;

        } catch (Exception $e) {
            throw new GatewayException('Gagal membuat transaksi PayPal: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Capture order PayPal yang sudah di-approve pembeli.
     *
     * Order PayPal (intent CAPTURE) baru benar-benar dibayar setelah di-capture.
     * Panggil method ini di halaman return_url (parameter ?token= berisi PayPal order ID)
     * atau saat menerima webhook CHECKOUT.ORDER.APPROVED.
     *
     * @return array{
     *     transaction_status: string,
     *     paypal_status: string,
     *     order_id: string,
     *     paypal_order_id: string,
     *     capture_id: string|null,
     *     amount: float|null,
     *     currency: string|null,
     *     raw_response: array
     * }
     */
    public function captureOrder(string $paypalOrderId): array
    {
        if (trim($paypalOrderId) === '') {
            throw new InvalidParameterException('PayPal order ID wajib diisi untuk capture.');
        }

        try {
            $apiResponse = $this->client->getOrdersController()->captureOrder([
                'id' => $paypalOrderId,
                'prefer' => 'return=representation',
                // Idempotency: capture ganda untuk order yang sama tidak menagih dua kali.
                'paypalRequestId' => 'capture-' . $paypalOrderId,
            ]);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Gagal capture order PayPal: ' . $e->getMessage());
        }

        $statusCode = $apiResponse->getStatusCode();
        if ($statusCode !== 201 && $statusCode !== 200) {
            throw new GatewayException('Gagal capture order PayPal. Status code: ' . $statusCode);
        }

        $order = $apiResponse->getResult();

        $capture = null;
        $customId = '';
        foreach ($order->getPurchaseUnits() ?? [] as $unit) {
            if ($customId === '') {
                $customId = (string) $unit->getCustomId();
            }
            $payments = $unit->getPayments();
            $captures = $payments ? $payments->getCaptures() : null;
            if (!empty($captures)) {
                $capture = $captures[0];
                break;
            }
        }

        $captureStatus = $capture ? strtoupper((string) $capture->getStatus()) : '';
        switch ($captureStatus) {
            case 'COMPLETED':
                $status = PaymentStatus::SUCCESS;
                break;
            case 'PENDING':
                $status = PaymentStatus::PENDING;
                break;
            case 'DECLINED':
            case 'FAILED':
                $status = PaymentStatus::FAILED;
                break;
            case 'REFUNDED':
            case 'PARTIALLY_REFUNDED':
                $status = PaymentStatus::REFUNDED;
                break;
            default:
                $status = PaymentStatus::UNKNOWN;
        }

        $money = $capture ? $capture->getAmount() : null;

        return [
            'transaction_status' => $status,
            'paypal_status' => (string) $order->getStatus(),
            'order_id' => $customId !== '' ? $customId : (string) ($capture ? $capture->getCustomId() : ''),
            'paypal_order_id' => (string) $order->getId(),
            'capture_id' => $capture ? $capture->getId() : null,
            'amount' => $money ? (float) $money->getValue() : null,
            'currency' => $money ? $money->getCurrencyCode() : null,
            'raw_response' => method_exists($order, 'jsonSerialize')
                ? (array) json_decode((string) json_encode($order), true)
                : [],
        ];
    }
}
