<?php

namespace GusviraDigital\GdpPaymentGateway\Contracts;

use GusviraDigital\GdpPaymentGateway\Libraries\PaymentResponse;

interface PaymentControllerInterface
{
    /**
     * Handle pembuatan transaksi
     */
    public function createTransaction(array $params): PaymentResponse;

    /**
     * Mempersiapkan data untuk response atau transient
     */
    public function prepareTransientData(PaymentResponse $response, array $baseData): array;

    /**
     * Memverifikasi dan menerjemahkan notifikasi webhook.
     *
     * @param mixed $payload Raw body request (string) — disarankan; beberapa provider mewajibkannya
     * @param array $headers Header request (nama header bebas huruf besar/kecil)
     * @return array<string, mixed>
     *     status = 'success': transaction_status (PaymentStatus), order_id, amount, currency, reference, raw_response, provider.
     *     status = 'ignored': provider, message — event tidak terkait pembayaran; balas HTTP 200.
     *
     * @throws \GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException
     * @throws \GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException
     * @throws \GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException
     */
    public function handleCallback($payload, array $headers = []): array;
}
