<?php

namespace GusviraDigital\GdpPaymentGateway\Gateways;

use Exception;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Transaction;

class MidtransCoreGateway
{
    private string $serverKey;
    private string $clientKey;
    private bool $isProduction;

    public function __construct(?string $serverKey = null, ?string $clientKey = null, ?bool $isProduction = null)
    {
        $this->serverKey = $serverKey ?? '';
        $this->clientKey = $clientKey ?? '';
        $this->isProduction = $isProduction ?? false;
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

    /**
     * @return mixed Objek respons Midtrans (stdClass)
     */
    public function charge(array $params)
    {
        $this->configure();

        try {
            return CoreApi::charge($params);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Midtrans Charge Failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return mixed Objek respons Midtrans (stdClass)
     */
    public function status(string $orderId)
    {
        $this->configure();

        try {
            return Transaction::status($orderId);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Midtrans Status Check Failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return mixed Objek respons Midtrans (stdClass)
     */
    public function cancel(string $orderId)
    {
        $this->configure();

        try {
            return Transaction::cancel($orderId);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Midtrans Cancel Failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return mixed Objek respons Midtrans (stdClass)
     */
    public function refund(string $orderId, ?int $amount = null, string $reason = '')
    {
        $params = ['reason' => $reason];
        if ($amount !== null) {
            $params['amount'] = $amount;
        }

        $this->configure();

        try {
            return Transaction::refund($orderId, $params);
        } catch (PaymentExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GatewayException('Midtrans Refund Failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
