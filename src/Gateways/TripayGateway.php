<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use Exception;
use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use ZerosDev\TriPay\Client;
use ZerosDev\TriPay\Support\Constant;
use ZerosDev\TriPay\Transaction;

class TripayGateway implements PaymentGatewayInterface
{
    private string $apiKey;
    private string $privateKey;
    private string $merchantCode;
    private bool $isProduction;
    private string $returnUrl;
    private string $callbackUrl;

    public function __construct(?string $apiKey = null, ?string $privateKey = null, ?string $merchantCode = null, ?bool $isProduction = null, ?string $returnUrl = null, ?string $callbackUrl = null)
    {
        $this->apiKey = $apiKey ?? '';
        $this->privateKey = $privateKey ?? '';
        $this->merchantCode = $merchantCode ?? '';
        $this->isProduction = $isProduction ?? false;
        $this->returnUrl = $returnUrl ?? '';
        $this->callbackUrl = $callbackUrl ?? '';
    }

    private function getClient(): Client
    {
        return new Client([
            'api_key' => $this->apiKey,
            'private_key' => $this->privateKey,
            'merchant_code' => $this->merchantCode,
            'mode' => $this->isProduction ? Constant::MODE_PRODUCTION : Constant::MODE_DEVELOPMENT,
        ]);
    }

    public function createTransaction(array $params): PaymentResponse
    {
        try {
            $customer = $params['customer_details'] ?? [];
            if (empty($customer['email'])) {
                throw new InvalidParameterException('Tripay membutuhkan email pelanggan (customer_details.email).');
            }

            $transaction = new Transaction($this->getClient());

            // Tripay menghitung total tagihan dari order_items, jadi total item WAJIB sama dengan amount.
            $items = !empty($params['item_details']) && is_array($params['item_details'])
                ? $params['item_details']
                : [['name' => $params['description'] ?? 'Payment', 'price' => $params['amount'], 'quantity' => 1]];

            $total = 0;
            foreach ($items as $item) {
                $price = $item['price'] ?? null;
                $quantity = $item['quantity'] ?? 1;
                if (!self::isWholeNumber($price) || !self::isWholeNumber($quantity) || (int) $quantity < 1) {
                    throw new InvalidParameterException('Harga dan jumlah item Tripay harus bilangan bulat.');
                }
                $transaction->addOrderItem((string) ($item['name'] ?? 'Item'), (int) $price, (int) $quantity);
                $total += (int) $price * (int) $quantity;
            }

            if ($total !== (int) $params['amount']) {
                throw new InvalidParameterException("Total item ({$total}) tidak sama dengan amount ({$params['amount']}).");
            }

            $customerName = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
            $payload = [
                'method' => $params['method'] ?? 'BRIVA',
                'merchant_ref' => (string) $params['order_id'],
                'customer_name' => $customerName !== '' ? $customerName : 'Customer',
                'customer_email' => $customer['email'],
                'expired_time' => (int) ($params['expired_time'] ?? time() + (24 * 60 * 60)),
                'return_url' => $params['return_url'] ?? $this->returnUrl,
                'callback_url' => $params['callback_url'] ?? $this->callbackUrl,
            ];
            if (!empty($customer['phone'])) {
                $payload['customer_phone'] = $customer['phone'];
            }

            $result = $transaction->create($payload);
            $responseBody = json_decode((string) $result->getBody(), true);

            if (!is_array($responseBody)) {
                throw new GatewayException('Respons Tripay tidak valid (HTTP ' . $result->getStatusCode() . ').');
            }
            if (empty($responseBody['success']) || !is_array($responseBody['data'] ?? null)) {
                throw new GatewayException('Tripay Error: ' . ($responseBody['message'] ?? 'Unknown error'));
            }

            $data = $responseBody['data'];

            return new PaymentResponse(
                (string) ($data['checkout_url'] ?? ''),
                (string) ($data['reference'] ?? ''),
                'PENDING',
                $data
            );
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Gagal membuat transaksi Tripay: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param mixed $value
     */
    private static function isWholeNumber($value): bool
    {
        return is_numeric($value) && floor((float) $value) == (float) $value;
    }
}
