<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use Exception;
use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidParameterException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransGateway implements PaymentGatewayInterface
{
    private string $serverKey;
    private string $clientKey;
    private bool $isProduction;
    private string $returnUrl;

    /**
     * @param string $mode Tidak dipakai (selalu Snap); dipertahankan demi kompatibilitas. Gunakan MidtransCoreGateway untuk Core API.
     */
    public function __construct(?string $serverKey = null, ?string $clientKey = null, string $mode = 'snap', ?bool $isProduction = null, ?string $returnUrl = null)
    {
        $this->serverKey = $serverKey ?? '';
        $this->clientKey = $clientKey ?? '';
        $this->isProduction = $isProduction ?? false;
        $this->returnUrl = $returnUrl ?? '';
    }

    /**
     * Midtrans SDK menyimpan konfigurasi secara global (static), jadi selalu diset ulang
     * tepat sebelum memanggil API agar kunci tidak tertukar antar instance.
     */
    private function configure(): void
    {
        if (trim($this->serverKey) === '') {
            throw new InvalidConfigException('Midtrans server_key belum dikonfigurasi.');
        }

        Config::$serverKey = $this->serverKey;
        Config::$clientKey = $this->clientKey;
        Config::$isProduction = $this->isProduction;
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function createTransaction(array $params): PaymentResponse
    {
        try {
            if (empty($params['order_id']) || empty($params['amount'])) {
                throw new InvalidParameterException('Order ID dan Amount wajib diisi.');
            }

            $this->configure();

            $payload = [
                'transaction_details' => [
                    'order_id' => (string) $params['order_id'],
                    'gross_amount' => (int) $params['amount'],
                ],
            ];

            if (!empty($params['customer_details'])) {
                $payload['customer_details'] = $params['customer_details'];
            }

            if (!empty($params['item_details'])) {
                $payload['item_details'] = $params['item_details'];
            }

            if (!empty($params['callbacks'])) {
                $payload['callbacks'] = $params['callbacks'];
            } else {
                $finishUrl = $params['return_url'] ?? $this->returnUrl;
                if (!empty($finishUrl)) {
                    $payload['callbacks'] = ['finish' => $finishUrl];
                }
            }

            $snapTransaction = Snap::createTransaction($payload);

            return new PaymentResponse(
                (string) $snapTransaction->redirect_url,
                (string) $params['order_id'],
                'PENDING',
                (array) $snapTransaction
            );
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Gagal membuat transaksi Midtrans: ' . $e->getMessage(), 0, $e);
        }
    }
}
