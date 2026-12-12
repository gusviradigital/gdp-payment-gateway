<?php

namespace GusviraDigital\GdpPaymentGateway\Libraries;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

class PaymentResponse
{
    /**
     * @var string URL untuk redirect user ke halaman pembayaran
     */
    public string $paymentUrl;

    /**
     * @var string Referensi order/transaksi
     */
    public string $reference;

    /**
     * @var string Status awal pembayaran (biasanya PENDING)
     */
    public string $status;

    /**
     * @var array Payload mentah dari gateway
     */
    public array $payload;

    /**
     * @var array Kumpulan action/URL yang disediakan oleh gateway (misal: deeplink, qr-code)
     */
    public array $actions;

    public function __construct(string $paymentUrl, string $reference, string $status, array $payload = [], array $actions = [])
    {
        $this->paymentUrl = $paymentUrl;
        $this->reference = $reference;
        $this->status = $status;
        $this->payload = $payload;
        $this->actions = $actions;
    }

    /**
     * Status awal dalam format baku (konstanta PaymentStatus).
     * $status berisi status mentah dari gateway (mis. "PENDING", "pending", "REQUIRES_ACTION").
     */
    public function transactionStatus(): string
    {
        switch (strtoupper($this->status)) {
            case 'PENDING':
            case 'UNPAID':
            case 'REQUIRES_ACTION':
            case 'ACCEPTING_PAYMENTS':
            case 'AUTHORIZE':
                return PaymentStatus::PENDING;
            case 'PAID':
            case 'SETTLED':
            case 'SETTLEMENT':
            case 'CAPTURE':
            case 'SUCCEEDED':
            case 'COMPLETED':
                return PaymentStatus::SUCCESS;
            case 'EXPIRED':
            case 'EXPIRE':
                return PaymentStatus::EXPIRED;
            case 'FAILED':
            case 'FAILURE':
            case 'DENY':
            case 'CANCEL':
            case 'CANCELED':
                return PaymentStatus::FAILED;
            default:
                return PaymentStatus::UNKNOWN;
        }
    }
}
